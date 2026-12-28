/**
 * @file
 * Suggests municipalities and changes the forecast without reloading the page.
 *
 * Everything also works without this file: the form and the links lead to the
 * same URLs that are requested here.
 */

((Drupal, once) => {
  const BLOCK = '[data-aemet-forecast]';
  const RESULT = '[data-aemet-forecast-result]';
  const DELAY = 200;

  /**
   * Builds the URL of this page for another search.
   */
  function buildUrl(name, value) {
    const url = new URL(window.location.href);
    url.searchParams.delete('place');
    url.searchParams.delete('municipality');
    url.searchParams.set(name, value);
    return url.href;
  }

  function init(form) {
    const block = form.closest(BLOCK);
    const input = form.querySelector('input');
    const list = document.createElement('ul');
    let active = -1;
    let timer;
    let suggestionsRequest;
    let pageRequest;
    let shown = window.location.search;

    list.id = `${input.id}-suggestions`;
    list.className = 'aemet-forecast-search__suggestions';
    list.hidden = true;
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', Drupal.t('Municipalities'));
    input.after(list);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'false');

    function setActive(index) {
      active = index;
      [...list.children].forEach((option, i) => {
        option.setAttribute('aria-selected', String(i === index));
      });
      if (index < 0) {
        input.removeAttribute('aria-activedescendant');
      } else {
        input.setAttribute('aria-activedescendant', list.children[index].id);
      }
    }

    function close() {
      clearTimeout(timer);
      suggestionsRequest?.abort();
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      setActive(-1);
    }

    /**
     * Takes the result of another URL of this page and shows it here.
     */
    async function load(url, addToHistory) {
      close();
      pageRequest?.abort();
      const request = new AbortController();
      pageRequest = request;
      const result = block.querySelector(RESULT);
      result.setAttribute('aria-busy', 'true');
      try {
        const response = await fetch(url, { signal: request.signal });
        if (!response.ok) {
          throw new Error(`HTTP status ${response.status}`);
        }
        const page = new DOMParser().parseFromString(
          await response.text(),
          'text/html',
        );
        // There may be several blocks, always in the same order.
        const index = [...document.querySelectorAll(BLOCK)].indexOf(block);
        const newBlock = page.querySelectorAll(BLOCK)[index];
        const newResult = document.adoptNode(newBlock.querySelector(RESULT));

        shown = new URL(url).search;
        Drupal.detachBehaviors(result);
        result.replaceWith(newResult);
        Drupal.attachBehaviors(newResult);
        input.value = newBlock.querySelector('input').value;
        if (addToHistory) {
          window.history.pushState(null, '', url);
        }

        const message = newResult.querySelector('[data-aemet-forecast-message]');
        const place = newResult.querySelector('.aemet-forecast__place');
        if (message) {
          Drupal.announce(message.textContent.trim());
        } else if (place) {
          Drupal.announce(
            Drupal.t('Showing the forecast for @place', {
              '@place': place.textContent,
            }),
          );
        }
      } catch (error) {
        // A newer request replaced this one. Otherwise, let the browser try.
        if (error.name !== 'AbortError') {
          window.location.assign(url);
        }
      }
    }

    function show(suggestions) {
      list.replaceChildren(
        ...suggestions.map(({ code, label }, index) => {
          const option = document.createElement('li');
          option.id = `${list.id}-${index}`;
          option.setAttribute('role', 'option');
          option.lang = 'es';
          option.textContent = label;
          option.addEventListener('click', () =>
            load(buildUrl('municipality', code), true),
          );
          return option;
        }),
      );
      setActive(-1);
      list.hidden = suggestions.length === 0;
      input.setAttribute('aria-expanded', String(!list.hidden));
      if (suggestions.length) {
        Drupal.announce(
          Drupal.formatPlural(
            suggestions.length,
            '1 municipality found',
            '@count municipalities found',
          ),
        );
      }
    }

    async function suggest() {
      suggestionsRequest?.abort();
      const request = new AbortController();
      suggestionsRequest = request;
      const url = new URL(form.dataset.suggestionsUrl, window.location.href);
      url.searchParams.set('place', input.value);
      try {
        const response = await fetch(url, { signal: request.signal });
        show(response.ok ? await response.json() : []);
      } catch (error) {
        // Suggestions are optional: the form can still be sent.
        if (error.name !== 'AbortError') {
          close();
        }
      }
    }

    input.addEventListener('input', () => {
      clearTimeout(timer);
      if (input.value.trim().length < 2) {
        close();
        return;
      }
      timer = setTimeout(suggest, DELAY);
    });

    input.addEventListener('keydown', (event) => {
      const count = list.children.length;
      if (event.isComposing || list.hidden) {
        return;
      }
      if (event.key === 'ArrowDown') {
        setActive((active + 1) % count);
      } else if (event.key === 'ArrowUp') {
        setActive(active <= 0 ? count - 1 : active - 1);
      } else if (event.key === 'Enter' && active >= 0) {
        list.children[active].click();
      } else if (event.key === 'Escape') {
        close();
      } else {
        return;
      }
      event.preventDefault();
    });

    // Keep the focus in the field while an option is clicked.
    list.addEventListener('mousedown', (event) => event.preventDefault());
    input.addEventListener('blur', close);

    form.addEventListener('submit', (event) => {
      event.preventDefault();
      load(buildUrl('place', input.value), true);
    });

    block.addEventListener('click', (event) => {
      const link = event.target.closest('[data-aemet-forecast-message] a');
      if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
        event.preventDefault();
        // The link is about to disappear, so do not lose the focus with it.
        input.focus();
        load(link.href, true);
      }
    });

    window.addEventListener('popstate', () => {
      // Links to a part of the page, such as "#main-content", also get here.
      if (window.location.search !== shown) {
        load(window.location.href, false);
      }
    });
  }

  Drupal.behaviors.aemetForecastSearch = {
    attach(context) {
      once(
        'aemet-forecast-search',
        '[data-aemet-forecast-search]',
        context,
      ).forEach(init);
    },
  };
})(Drupal, once);
