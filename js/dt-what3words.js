/*
 * dt-what3words — What3Words geocoding override for Disciple.Tools location fields.
 *
 * This registers a capture-phase listener for the `dt:geocode` event dispatched by the
 * Disciple.Tools location web component (dt-location-map-item). The event is the override
 * seam for geocoding; this plugin tries What3Words first and falls back to the component's
 * built-in provider (Mapbox/Google) when What3Words can't help.
 *
 * Event contract (CustomEvent 'dt:geocode', bubbles + composed + cancelable). detail:
 *   {
 *     type: 'search' | 'details' | 'reverse',
 *     query,                 // search: the text typed by the user
 *     suggestion,            // details: the suggestion the user selected
 *     lat, lng,              // reverse: the dropped-pin coordinates
 *     locale,
 *     onSuccess(result),     // search -> array of suggestions; details/reverse -> a single object
 *     onError(err),
 *     useDefault(),          // run the component's built-in provider for this same request
 *   }
 *
 * To take over a request: call event.preventDefault() (synchronously, in capture phase) so the
 * component does not also run its built-in default, then resolve via onSuccess/useDefault.
 * To decline: simply return — the component runs its built-in default.
 *
 * The What3Words API key lives server-side; everything here goes through the plugin REST proxy.
 */
(function () {
  const settings = window.dt_what3words || {};
  if (!settings.rest_root) {
    return;
  }

  function restUrl(path) {
    return settings.rest_root.replace(/\/$/, '') + '/' + path;
  }

  async function w3wFetch(path, params) {
    const url = new URL(restUrl(path), window.location.origin);
    Object.entries(params || {}).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== '') {
        url.searchParams.set(key, value);
      }
    });
    const res = await fetch(url.toString(), {
      headers: { 'X-WP-Nonce': settings.nonce, Accept: 'application/json' },
      credentials: 'same-origin',
    });
    if (!res.ok) {
      let message = 'What3Words request failed';
      try {
        const body = await res.json();
        message = body.message || message;
      } catch (e) {
        /* ignore non-JSON error bodies */
      }
      throw new Error(message);
    }
    return res.json();
  }

  /*
   * Detect (partial) 3-word addresses so that ordinary place-name searches still go to the
   * built-in provider. A 3-word address has letter tokens separated by dots (or CJK separators);
   * single-word input (e.g. "London") is not treated as What3Words.
   */
  function looksLikeW3W(query) {
    if (!query) {
      return false;
    }
    const cleaned = String(query)
      .trim()
      .replace(/^\/+/, '');
    const parts = cleaned.split(/[.．。･・]/);
    if (parts.length < 2 || parts.length > 3) {
      return false;
    }
    return parts.every((part, idx) =>
      idx === parts.length - 1
        ? /^[\p{L}\p{M}'-]*$/u.test(part) // allow the last token to be partial while typing
        : /^[\p{L}\p{M}'-]+$/u.test(part),
    );
  }

  async function handle(type, detail) {
    if (type === 'search') {
      const data = await w3wFetch('autosuggest', {
        input: String(detail.query).replace(/^\/+/, ''),
      });
      const suggestions = (data && data.suggestions) || [];
      return suggestions.map((s) => ({
        label: '///' + s.words,
        nearestPlace: s.nearestPlace,
        _w3wWords: s.words,
        level: 'place',
        source: 'user',
      }));
    }

    if (type === 'details') {
      const words = detail.suggestion && detail.suggestion._w3wWords;
      if (!words) {
        return null;
      }
      const data = await w3wFetch('convert-to-coordinates', { words });
      if (!data || !data.coordinates) {
        return null;
      }
      return {
        ...detail.suggestion,
        lat: data.coordinates.lat,
        lng: data.coordinates.lng,
        level: 'place',
        label: '///' + data.words,
        source: 'user',
      };
    }

    if (type === 'reverse') {
      const data = await w3wFetch('convert-to-3wa', {
        lat: detail.lat,
        lng: detail.lng,
      });
      if (!data || !data.coordinates) {
        return null;
      }
      return {
        lat: data.coordinates.lat,
        lng: data.coordinates.lng,
        level: 'place',
        label: '///' + data.words,
        source: 'user',
      };
    }

    return null;
  }

  document.addEventListener(
    'dt:geocode',
    (event) => {
      const detail = event.detail || {};
      const { type } = detail;

      let willHandle = false;
      if (type === 'search') {
        willHandle = looksLikeW3W(detail.query);
      } else if (type === 'details') {
        willHandle = !!(detail.suggestion && detail.suggestion._w3wWords);
      } else if (type === 'reverse') {
        willHandle = true;
      }

      // Decline: let the component run its built-in Mapbox/Google provider.
      if (!willHandle) {
        return;
      }

      // Claim the request so the component does not also run its default.
      if (typeof event.preventDefault === 'function') {
        event.preventDefault();
      }
      if (typeof event.stopImmediatePropagation === 'function') {
        event.stopImmediatePropagation();
      }

      Promise.resolve()
        .then(() => handle(type, detail))
        .then((result) => {
          const hasResult = Array.isArray(result) ? result.length > 0 : !!result;
          if (hasResult && typeof detail.onSuccess === 'function') {
            detail.onSuccess(result);
          } else if (typeof detail.useDefault === 'function') {
            // What3Words found nothing -> fall back to the built-in provider.
            detail.useDefault();
          } else if (typeof detail.onSuccess === 'function') {
            detail.onSuccess(Array.isArray(result) ? [] : null);
          }
        })
        .catch((err) => {
          // On any What3Words failure, fall back rather than break the field.
          // eslint-disable-next-line no-console
          console.error('[dt-what3words]', err);
          if (typeof detail.useDefault === 'function') {
            detail.useDefault();
          } else if (typeof detail.onError === 'function') {
            detail.onError(err);
          }
        });
    },
    true, // capture phase: run before the component's bubble-phase default
  );
})();
