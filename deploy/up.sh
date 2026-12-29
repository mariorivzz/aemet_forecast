#!/usr/bin/env bash
# Creates the local cluster if needed, and deploys the current code to it.
set -eu -o pipefail
cd "$(dirname "$0")/.."

cluster=tiempo
overlay=deploy/k8s/overlays/local
# Always say which cluster: the active one could be another.
k() { kubectl --context "kind-$cluster" --namespace tiempo "$@"; }
step() { printf '\n\033[1m==> %s\033[0m\n' "$1"; }

for tool in docker kind kubectl openssl; do
  command -v "$tool" > /dev/null || { echo "Falta $tool" >&2; exit 1; }
done

if ! kind get clusters 2> /dev/null | grep -qx "$cluster"; then
  step "Creando el clúster"
  kind create cluster --config deploy/kind.yaml --wait 120s
fi

# Created once. MariaDB only reads its password the first time it starts.
umask 077
secret() { openssl rand -hex 24; }
[ -f $overlay/database.env ] || printf 'DB_PASSWORD=%s\nROOT_PASSWORD=%s\n' "$(secret)" "$(secret)" > $overlay/database.env
[ -f $overlay/admin.env ] || printf 'ADMIN_PASSWORD=%s\n' "$(secret)" > $overlay/admin.env
if [ ! -f $overlay/site.env ]; then
  key=$(sed -n 's/^ *- *AEMET_API_KEY=//p' .ddev/config.local.yaml 2> /dev/null | tr -d '\r' || true)
  printf 'HASH_SALT=%s\nAEMET_API_KEY=%s\n' "$(secret)" "$key" > $overlay/site.env
fi

step "Construyendo la imagen"
# The provenance includes the date, which would change the tag in every build.
docker build --quiet --provenance=false --file deploy/Dockerfile --tag aemet-site:dev .
# The tag depends on the content. With a fixed tag, Kubernetes would not see
# that the image has changed.
tag=$(docker image inspect --format '{{.Id}}' aemet-site:dev | cut -d: -f2 | cut -c1-12)
docker tag aemet-site:dev "aemet-site:$tag"
if ! docker exec "$cluster-control-plane" crictl inspecti "docker.io/library/aemet-site:$tag" > /dev/null 2>&1; then
  kind load docker-image "aemet-site:$tag" --name "$cluster"
fi
manifests=$(kubectl kustomize $overlay | sed "s|image: aemet-site:dev|image: aemet-site:$tag|")

step "Base de datos e instalación"
k delete job setup --ignore-not-found
# First everything except the web: the new code needs its database updated.
k apply -l app.kubernetes.io/component!=web -f - <<< "$manifests"
k rollout status statefulset/database --timeout 5m
if ! k wait --for=condition=Complete job/setup --timeout 10m; then
  k logs job/setup --tail 40
  exit 1
fi

step "Web"
k apply -l app.kubernetes.io/component=web -f - <<< "$manifests"
k rollout status deployment/web --timeout 5m

step "Listo: http://localhost:8088"
echo "Usuario: admin. Contraseña: $overlay/admin.env"
