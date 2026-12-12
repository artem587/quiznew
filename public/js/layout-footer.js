/* Shared Wikimedia Commons image picker. One picker per image field/group; safe to load twice. */
(() => {
  'use strict';
  if (window.__quizSpaceWikimediaPicker) return;
  window.__quizSpaceWikimediaPicker = true;

  const FILE_SELECTOR = 'input[type="file"][accept*="image" i],input[type="file"][name*="image" i],input[type="file"][name*="picture" i],input[type="file"][name*="photo" i],input[type="file"][name*="avatar" i],input[type="file"][name*="thumbnail" i]';
  // Some older editors use a plain text input (without type="url") for image URLs.
  const URL_SELECTOR = 'input[name*="image_url" i],input[name*="picture_url" i],input[name*="photo_url" i],input[name*="media_url" i],input[type="url"][name*="image" i],input[type="url"][name*="picture" i],input[type="url"][name*="photo" i],input[type="url"][name*="media" i]';
  const GROUP_SELECTOR = '.grid2 > div,.letters-image-fields,.bank-image-field,.image-field,.question-editor,.quiz-question-editor,.fc-item,.pair-editor-item,.matching-pair-editor,.matching-row,.roulette-segment-editor,.memory-item,.memory-card-editor,.letters-item-card,.letters-task-card,.live-question,.card[data-question]';
  const API = 'https://commons.wikimedia.org/w/api.php';
  const resultCache = new Map();
  const CACHE_TTL = 45_000;
  const MAX_CACHE = 24;

  const searchUrl = term => 'https://commons.wikimedia.org/wiki/Special:MediaSearch?type=image&search=' + encodeURIComponent(term);
  const textOnly = value => {
    const node = document.createElement('textarea');
    node.innerHTML = String(value ?? '').replace(/<br\s*\/?\s*>/gi, ' ');
    return node.value.replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();
  };
  const isBackgroundBox = box => box?.dataset.mediaPurpose === 'background' || !!box?.closest('.qs-settings-background');

  function fieldGroup(input) {
    return input.closest(GROUP_SELECTOR)
      || input.closest('.qs-settings-background')
      || input.closest('label')?.parentElement
      || input.parentElement?.parentElement
      || input.parentElement
      || input.form
      || document;
  }

  function makeElement(tag, className, text) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined) el.textContent = text;
    return el;
  }

  function pairedUrl(fileInput, group) {
    const name = fileInput.name || '';
    const patterns = [
      [/^question_image_(\d+)$/, i => `image_url[${i}]`],
      [/^image_file_(\d+)$/, i => `image_url[${i}]`],
      [/^card_image_(\d+)$/, i => `card_image_url[${i}]`],
      [/^(prompt|answer)_image_(\d+)$/, (side, i) => `${side}_image_url[${i}]`],
      [/^(front|back)_image_(\d+)$/, (side, i) => `${side}_image_url[${i}]`],
      [/^segment_image_(\d+)$/, i => `segment_image_url[${i}]`],
      [/^letter_image_(\d+)$/, () => 'image_url[]'],
      [/^image$/, () => 'image_url'],
      [/^front_image$/, () => 'front_image_url'],
      [/^back_image$/, () => 'back_image_url']
    ];
    let desired = '';
    for (const [pattern, make] of patterns) {
      const match = name.match(pattern);
      if (match) { desired = make(...match.slice(1)); break; }
    }
    const local = [...(group.querySelectorAll?.(URL_SELECTOR) || [])];
    const formFields = fileInput.form ? [...fileInput.form.querySelectorAll(URL_SELECTOR)] : [];
    const candidates = [...new Set([...local, ...formFields])];
    if (desired) {
      const exact = candidates.find(input => input.name === desired);
      if (exact) return exact;
    }
    if (local.length === 1) return local[0];
    // Resolve the nearest image URL field when the template uses a legacy name.
    const fileLabel = fileInput.closest('label');
    const nearby = fileLabel?.parentElement;
    if (nearby) {
      const nearbyFields = [...nearby.querySelectorAll(URL_SELECTOR)];
      if (nearbyFields.length === 1) return nearbyFields[0];
    }
    return candidates.length === 1 ? candidates[0] : null;
  }

  function commonsFileUrl(value) {
    try {
      const url = new URL(String(value || ''));
      if (url.protocol !== 'https:' || url.hostname.toLowerCase() !== 'upload.wikimedia.org'
        || (url.port && url.port !== '443') || url.username || url.password || url.hash) return '';
      return /\.(?:jpe?g|png|webp|gif|svg|avif|tiff?)$/i.test(url.pathname) ? url.href : '';
    } catch (_) { return ''; }
  }

  function normalisePage(page, info) {
    const supportedMimeTypes = new Set(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml', 'image/avif']);
    if (!info || !supportedMimeTypes.has(String(info.mime || '').toLowerCase())) return null;
    // Commons can return a large original and a separately-sized thumbnail. Both must
    // be direct upload.wikimedia.org files; never render a wiki HTML page as an image.
    const original = commonsFileUrl(info.url || '');
    const thumb = commonsFileUrl(info.thumburl || '') || original;
    if (!original || !thumb) return null;
    const meta = info.extmetadata || {};
    const pageTitle = String(page.title || '');
    const title = pageTitle.replace(/^File:/i, '');
    const pageUrl = 'https://commons.wikimedia.org/wiki/' + encodeURIComponent(pageTitle).replace(/%3A/gi, ':').replace(/%20/g, '_');
    return {
      title,
      pageUrl,
      fileUrl: thumb,
      originalUrl: original,
      mime: String(info.mime || ''),
      license: textOnly(meta.LicenseShortName?.value) || textOnly(meta.UsageTerms?.value) || 'Ліцензію не вказано',
      licenseUrl: /^https:\/\//i.test(String(meta.LicenseUrl?.value || '')) ? String(meta.LicenseUrl.value) : '',
      artist: textOnly(meta.Artist?.value) || '',
      credit: textOnly(meta.Credit?.value) || '',
      attributionRequired: textOnly(meta.AttributionRequired?.value) || ''
    };
  }

  async function commonsSearch(term, signal) {
    const key = term.normalize('NFC').toLocaleLowerCase();
    const cached = resultCache.get(key);
    if (cached && Date.now() - cached.time < CACHE_TTL) return cached.items;

    const params = new URLSearchParams({
      action: 'query', format: 'json', formatversion: '2', origin: '*',
      generator: 'search', gsrsearch: term, gsrnamespace: '6', gsrwhat: 'text',
      gsrlimit: '40', prop: 'imageinfo', iilimit: '1',
      iiprop: 'url|mime|extmetadata', iiurlwidth: '900'
    });
    const response = await fetch(`${API}?${params.toString()}`, {
      method: 'GET', mode: 'cors', credentials: 'omit', signal,
      headers: { 'Accept': 'application/json' }
    });
    if (!response.ok) throw new Error(`Wikimedia Commons відповів з помилкою (${response.status}).`);
    const data = await response.json();
    if (data.error) throw new Error(data.error.info || 'Не вдалося виконати пошук.');
    const pages = Array.isArray(data.query?.pages) ? data.query.pages : Object.values(data.query?.pages || {});
    const unique = new Map();
    pages.forEach(page => {
      const item = normalisePage(page, page.imageinfo?.[0]);
      if (item && !unique.has(item.originalUrl)) unique.set(item.originalUrl, item);
    });
    const items = [...unique.values()];
    resultCache.set(key, { time: Date.now(), items });
    while (resultCache.size > MAX_CACHE) resultCache.delete(resultCache.keys().next().value);
    return items;
  }

  function showFallback(results, term, message) {
    results.replaceChildren();
    const note = makeElement('p', 'wikimedia-open-note', `${message} Можна відкрити пошук напряму на Wikimedia Commons.`);
    const link = makeElement('a', 'btn primary small', 'Відкрити пошук Wikimedia Commons ↗');
    link.href = searchUrl(term);
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    results.append(note, link);
  }

  function setSelectionStatus(box, item, background = false) {
    box.querySelectorAll('.wikimedia-selection-status').forEach(node => node.remove());
    const status = makeElement('span', 'wikimedia-selection-status', background ? 'Фонове зображення встановлено: ' : 'Зображення вибрано: ');
    const source = makeElement('a', 'wikimedia-selection-source', item.title || 'Wikimedia Commons');
    source.href = item.pageUrl;
    source.target = '_blank';
    source.rel = 'noopener noreferrer';
    status.append(source);
    if (item.artist || item.credit) status.append(document.createTextNode(` · ${item.artist || item.credit}`));
    if (item.license) status.append(document.createTextNode(` · ${item.license}`));
    box.append(status);
  }

  function chooseBackgroundUrl(item) {
    return commonsFileUrl(item.originalUrl) || commonsFileUrl(item.fileUrl) || '';
  }

  function selectImage(box, item, urlTarget, card) {
    if (isBackgroundBox(box)) {
      const url = chooseBackgroundUrl(item);
      if (!url) {
        const status = makeElement('span', 'wikimedia-selection-status is-error', 'Для цього зображення немає прямого оригінального URL. Виберіть інший результат.');
        box.querySelectorAll('.wikimedia-selection-status').forEach(node => node.remove());
        box.append(status);
        return;
      }
      applyBackground(box, item, url, item.fileUrl || url, card);
      return;
    }
    if (!urlTarget) {
      const status = makeElement('span', 'wikimedia-selection-status is-error', 'Не знайдено поле для збереження URL зображення.');
      box.querySelectorAll('.wikimedia-selection-status').forEach(node => node.remove());
      box.append(status);
      return;
    }
    const selectedUrl = item.originalUrl || item.fileUrl;
    urlTarget.value = selectedUrl;
    urlTarget.dataset.commonsSourceUrl = item.pageUrl;
    urlTarget.dataset.commonsTitle = item.title || '';
    urlTarget.dataset.commonsLicense = item.license || '';
    urlTarget.dataset.commonsLicenseUrl = item.licenseUrl || '';
    urlTarget.dataset.commonsArtist = item.artist || '';
    urlTarget.dataset.commonsCredit = item.credit || '';
    urlTarget.dataset.commonsAttributionRequired = item.attributionRequired || '';
    urlTarget.dispatchEvent(new Event('input', { bubbles: true }));
    urlTarget.dispatchEvent(new Event('change', { bubbles: true }));

    const group = fieldGroup(urlTarget);
    const preview = group.querySelector('img.editor-image,img.question-image,img.match-image,img.memory-preview');
    if (preview) preview.src = item.fileUrl || selectedUrl;
    box.querySelectorAll('.wikimedia-result.is-selected').forEach(node => {
      node.classList.remove('is-selected');
      node.querySelector('.wikimedia-result__image')?.setAttribute('aria-pressed', 'false');
    });
    card?.classList.add('is-selected');
    card?.querySelector('.wikimedia-result__image')?.setAttribute('aria-pressed', 'true');
    const panel = box.querySelector('.media-search-panel');
    const trigger = box.querySelector('[data-media-open]');
    if (panel) panel.hidden = true;
    trigger?.setAttribute('aria-expanded', 'false');
    setSelectionStatus(box, item, false);
  }

  async function applyBackground(box, item, imageUrl, previewUrl = imageUrl, card = null) {
    const panel = document.getElementById('qs-settings-panel');
    const status = document.getElementById('qs-settings-status');
    if (!panel?.dataset.backgroundSetUrl) {
      if (status) { status.textContent = 'Не налаштовано збереження фонового зображення.'; status.classList.add('is-error'); }
      return;
    }
    const say = (message, error = false) => {
      if (status) { status.textContent = message; status.classList.toggle('is-error', error); }
    };
    const verifyImage = async (sources) => {
      let lastError = null;
      for (const source of [...new Set(sources.filter(Boolean))]) {
        try {
          await new Promise((resolve, reject) => {
            const probe = new Image();
            const timeout = window.setTimeout(() => { probe.src = ''; reject(new Error('Зображення не завантажилося вчасно.')); }, 12000);
            probe.onload = () => { window.clearTimeout(timeout); resolve(true); };
            probe.onerror = () => { window.clearTimeout(timeout); reject(new Error('Це зображення недоступне.')); };
            probe.src = source;
            if (probe.complete && probe.naturalWidth > 0) { window.clearTimeout(timeout); resolve(true); }
          });
          return source;
        } catch (error) { lastError = error; }
      }
      throw lastError || new Error('Це зображення недоступне. Виберіть інший результат.');
    };
    say('Перевіряємо зображення…');
    const attribution = {
      title: item.title || '', page_url: item.pageUrl || '', artist: item.artist || '',
      credit: item.credit || '', license: item.license || '', license_url: item.licenseUrl || ''
    };
    const form = new FormData();
    form.append('csrf', panel.dataset.csrf || '');
    form.append('background_size', document.getElementById('qs-background-size')?.value || 'cover');
    form.append('background_position', document.getElementById('qs-background-position')?.value || 'center center');
    form.append('background_overlay', String(Number(document.getElementById('qs-background-overlay')?.value || 32) / 100));
    form.append('background_attribution', JSON.stringify(attribution));
    try {
      // Verify the exact original first. Only fall back to the stable Commons
      // thumbnail when the original cannot be rendered by this browser.
      const usableImageUrl = await verifyImage([imageUrl, previewUrl]);
      form.append('background_url', usableImageUrl);
      const response = await fetch(panel.dataset.backgroundSetUrl, {
        method: 'POST', body: form, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok || !result.ok) throw new Error(result.error || `Не вдалося зберегти фон (${response.status}).`);
      const savedPath = result.path || usableImageUrl;
      panel.dataset.backgroundPath = savedPath;
      const applied = typeof window.qsApplySavedBackground === 'function' ? window.qsApplySavedBackground(savedPath) : false;
      if (!applied) throw new Error('Фон збережено, але браузер не зміг його відобразити. Перевірте тему «Зображення» та HTTPS.');
      const preview = document.getElementById('qs-background-preview');
      if (preview) preview.style.backgroundImage = `url(${JSON.stringify(document.body?.dataset.background || savedPath)})`;
      const remove = document.getElementById('qs-background-remove');
      if (remove) remove.disabled = false;
      const localFile = document.getElementById('qs-background-file');
      if (localFile) localFile.value = '';
      const localFileName = document.getElementById('qs-background-file-name');
      if (localFileName) localFileName.textContent = 'Файл не вибрано';
      const panelBox = box.querySelector('.media-search-panel');
      const trigger = box.querySelector('[data-media-open]');
      if (panelBox) panelBox.hidden = true;
      trigger?.setAttribute('aria-expanded', 'false');
      box.querySelectorAll('.wikimedia-result.is-selected').forEach(node => {
        node.classList.remove('is-selected');
        node.querySelector('.wikimedia-result__image')?.setAttribute('aria-pressed', 'false');
      });
      card?.classList.add('is-selected');
      card?.querySelector('.wikimedia-result__image')?.setAttribute('aria-pressed', 'true');
      setSelectionStatus(box, item, true);
      say(usableImageUrl !== imageUrl
        ? 'Оригінал недоступний для браузера, тому збережено робочу мініатюру Wikimedia. Фон застосовано.'
        : 'Фон збережено й застосовано. Тема «Зображення» увімкнена.');
    } catch (error) {
      say(error.message || 'Не вдалося застосувати фон.', true);
    }
  }

  function renderResults(box, results, items, term, urlTarget) {
    results.replaceChildren();
    if (!items.length) {
      showFallback(results, term, 'За цим запитом не знайдено зображень, які можна використати.');
      return;
    }
    items.forEach((item, index) => {
      const card = makeElement('article', 'wikimedia-result');
      card.dataset.fileUrl = item.originalUrl;
      card.tabIndex = 0;
      card.setAttribute('role', 'group');
      card.title = isBackgroundBox(box) ? 'Натисніть, щоб встановити як фон' : 'Натисніть, щоб вибрати зображення';
      const imageButton = makeElement('button', 'wikimedia-result__image');
      imageButton.type = 'button';
      imageButton.title = card.title;
      imageButton.setAttribute('aria-label', card.title);
      imageButton.setAttribute('aria-pressed', 'false');
      const image = document.createElement('img');
      image.src = item.fileUrl;
      image.alt = item.title;
      image.loading = index < 8 ? 'eager' : 'lazy';
      image.decoding = 'async';
      let triedOriginal = false;
      image.onerror = () => {
        if (!triedOriginal && item.originalUrl && item.originalUrl !== image.src) {
          triedOriginal = true;
          image.src = item.originalUrl;
          return;
        }
        image.hidden = true;
        imageButton.replaceChildren(makeElement('span', 'wikimedia-result__placeholder', 'Попередній перегляд недоступний'));
      };
      imageButton.append(image);
      imageButton.addEventListener('click', event => {
        event.preventDefault(); event.stopPropagation(); selectImage(box, item, urlTarget, card);
      });

      const body = makeElement('div', 'wikimedia-result__body');
      body.append(makeElement('b', 'wikimedia-result__title', item.title));
      body.append(makeElement('span', 'wikimedia-result__license', `Ліцензія: ${item.license}`));
      if (item.artist || item.credit) body.append(makeElement('span', 'wikimedia-result__artist', `Автор: ${item.artist || item.credit}`));
      const actions = makeElement('div', 'wikimedia-result__actions');
      const apply = makeElement('button', 'btn primary small', isBackgroundBox(box) ? 'Встановити як фон' : 'Вибрати зображення');
      apply.type = 'button';
      apply.addEventListener('click', event => {
        event.preventDefault(); event.stopPropagation(); selectImage(box, item, urlTarget, card);
      });
      const source = makeElement('a', 'wikimedia-result__source', 'Сторінка джерела ↗');
      source.href = item.pageUrl;
      source.target = '_blank';
      source.rel = 'noopener noreferrer';
      actions.append(apply, source);
      if (item.licenseUrl && /^https:\/\//i.test(item.licenseUrl)) {
        const licenseLink = makeElement('a', 'wikimedia-result__source', 'Текст ліцензії ↗');
        licenseLink.href = item.licenseUrl;
        licenseLink.target = '_blank';
        licenseLink.rel = 'noopener noreferrer';
        actions.append(licenseLink);
      }
      body.append(actions);
      card.append(imageButton, body);
      card.addEventListener('click', event => {
        if (event.target.closest('a,button')) return;
        event.preventDefault();
        selectImage(box, item, urlTarget, card);
      });
      card.addEventListener('keydown', event => {
        if (event.target !== card || !['Enter', ' '].includes(event.key)) return;
        event.preventDefault();
        selectImage(box, item, urlTarget, card);
      });
      results.append(card);
    });
  }

  function dedupePickers(box) {
    // A question/editor can legitimately contain several image fields. Only
    // collapse pickers that point to the exact same input; never remove a
    // neighbour's picker just because both live inside the same question card.
    const target = box?._targetInput || null;
    const group = target
      ? fieldGroup(target)
      : (box?.closest('.qs-settings-background') || box?.parentElement);
    if (!group?.querySelectorAll) return true;
    const all = [...group.querySelectorAll('.media-search')];
    if (all.length < 2) return true;

    if (target) {
      const duplicates = all.filter(item => item !== box && item._targetInput === target);
      duplicates.forEach(item => item.remove());
    } else if (isBackgroundBox(box)) {
      // The global settings panel has exactly one background picker. This
      // special case applies only to background pickers, not general editors.
      const duplicates = all.filter(item => item !== box && isBackgroundBox(item));
      duplicates.forEach(item => item.remove());
    }
    return box.isConnected;
  }

  function bind(box, explicitTarget = null) {
    if (!box) return;
    if (explicitTarget) box._targetInput = explicitTarget;
    if (!dedupePickers(box)) return;
    if (box.dataset.wikimediaBound === '1') return;
    box.dataset.wikimediaBound = '1';
    const open = box.querySelector('[data-media-open]');
    const panel = box.querySelector('.media-search-panel');
    const query = box.querySelector('[data-media-query]');
    const button = box.querySelector('[data-media-search-button]');
    const results = box.querySelector('[data-media-results]');
    const group = fieldGroup(box._targetInput || box) || box.parentElement || document;
    const urlTarget = box._targetInput || [...(group.querySelectorAll?.(URL_SELECTOR) || [])][0] || null;
    if (open) {
      open.type = 'button';
      open.classList.add('wikimedia-search-btn');
      open.textContent = '⌕ Знайти на Wikimedia Commons';
      open.setAttribute('aria-expanded', 'false');
    }
    if (button) button.type = 'button';
    if (results && !results.hasChildNodes()) results.append(makeElement('p', 'muted', 'Введіть запит, щоб побачити мініатюри зображень, ліцензію та кнопку вибору.'));

    open?.addEventListener('click', event => {
      event.preventDefault(); event.stopPropagation();
      const isOpening = !!panel?.hidden;
      if (panel) panel.hidden = !isOpening;
      open.setAttribute('aria-expanded', isOpening ? 'true' : 'false');
      if (isOpening) query?.focus();
    });

    let sequence = 0;
    let controller = null;
    let inFlightTerm = '';
    const doSearch = async () => {
      const term = query?.value.trim().replace(/\s+/g, ' ') || '';
      if (!term) {
        controller?.abort();
        controller = null;
        inFlightTerm = '';
        sequence++;
        if (button) { button.disabled = false; button.textContent = 'Знайти'; }
        results?.replaceChildren(makeElement('p', 'muted', 'Введіть запит для нового пошуку.'));
        query?.focus();
        return;
      }
      if (!results || !button) return;
      if (inFlightTerm === term && controller) return;
      controller?.abort();
      controller = new AbortController();
      inFlightTerm = term;
      const thisSequence = ++sequence;
      button.disabled = true;
      button.textContent = 'Шукаємо…';
      results.replaceChildren(makeElement('p', 'muted', 'Завантажуємо результати Wikimedia Commons…'));
      try {
        const items = await commonsSearch(term, controller.signal);
        if (thisSequence !== sequence) return;
        renderResults(box, results, items, term, box._targetInput || urlTarget);
      } catch (error) {
        if (error.name === 'AbortError' || thisSequence !== sequence) return;
        showFallback(results, term, error.message || 'Не вдалося завантажити результати.');
      } finally {
        if (thisSequence === sequence) {
          inFlightTerm = '';
          button.disabled = false;
          button.textContent = 'Знайти';
        }
      }
    };
    button?.addEventListener('click', event => { event.preventDefault(); event.stopPropagation(); doSearch(); });
    query?.addEventListener('keydown', event => {
      if (event.key === 'Enter') { event.preventDefault(); doSearch(); }
    });
  }

  function createPicker(input, targetInput = null) {
    if (!input || input.dataset.wikimediaPicker === '1') return;
    const group = fieldGroup(input);
    const target = targetInput || (input.matches(URL_SELECTOR) ? input : null) || (input.matches(FILE_SELECTOR) ? pairedUrl(input, group) : null);
    const existing = [...(group.querySelectorAll?.('.media-search') || [])];
    // Prefer an exact input binding. A single server-rendered legacy picker can
    // be adopted by the first matching input; multiple unbound pickers are
    // ambiguous and must not be re-used for another field.
    const exact = target ? existing.find(item => item._targetInput === target) : null;
    const unbound = existing.filter(item => !item._targetInput);
    const adoptable = unbound.length === 1 ? unbound[0] : null;
    const picker = exact || adoptable;
    if (picker) {
      if (target) picker._targetInput = target;
      bind(picker, picker._targetInput || target);
      input.dataset.wikimediaPicker = '1';
      return;
    }

    const box = document.createElement('div');
    box.className = 'media-search media-search--auto';
    box.dataset.mediaSearch = '';
    box._targetInput = target;
    if (input.id === 'qs-background-file' || input.name === 'background_file') box.dataset.mediaPurpose = 'background';
    box.innerHTML = `<button type="button" class="btn ghost small wikimedia-search-btn" data-media-open aria-expanded="false">⌕ Знайти на Wikimedia Commons</button>
      <div class="media-search-panel" hidden>
        <div class="media-search-panel__title"><b>Пошук зображень</b><span class="media-search-badge">Wikimedia Commons</span></div>
        <div class="inline-form"><input type="search" data-media-query placeholder="Наприклад: English classroom, cat, city" aria-label="Пошук на Wikimedia Commons"><button type="button" class="btn primary small" data-media-search-button>Знайти</button></div>
        <div class="media-search-results" data-media-results aria-live="polite"><p class="muted">Пошук зображень із відкритою ліцензією.</p></div>
      </div>`;
    const anchor = input.closest('label') || input;
    anchor.insertAdjacentElement('afterend', box);
    input.dataset.wikimediaPicker = '1';
    bind(box, target);
  }

  function process(scope = document) {
    if (!scope) return;
    if (scope.nodeType === 1 && scope.matches?.('.media-search')) bind(scope, scope._targetInput || null);
    scope.querySelectorAll?.('.media-search').forEach(box => bind(box, box._targetInput || null));
    const inputs = [
      ...(scope.matches?.(FILE_SELECTOR) ? [scope] : []), ...(scope.querySelectorAll?.(FILE_SELECTOR) || []),
      ...(scope.matches?.(URL_SELECTOR) ? [scope] : []), ...(scope.querySelectorAll?.(URL_SELECTOR) || [])
    ];
    inputs.forEach(input => {
      if (input.dataset.wikimediaPicker === '1') return;
      const group = fieldGroup(input);
      if (input.matches(FILE_SELECTOR)) createPicker(input, pairedUrl(input, group));
      else createPicker(input, input);
    });
  }

  const boot = () => {
    process(document);
    if (window.__quizSpaceWikimediaObserver) return;
    const observer = new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => {
      if (node.nodeType === 1) process(node);
    })));
    if (document.body) observer.observe(document.body, { childList: true, subtree: true });
    window.__quizSpaceWikimediaObserver = observer;
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
  else boot();
})();

/* Existing accessible confirmation dialog. */
(() => {
  if (window.__quizSpaceConfirmDialog) return;
  window.__quizSpaceConfirmDialog = true;
  const modal = document.getElementById('confirm-modal'), ok = document.getElementById('confirm-ok'), text = document.getElementById('confirm-text');
  if (!modal || !ok || !text) return;
  let form = null;
  function close() { modal.classList.remove('open'); modal.setAttribute('aria-hidden', 'true'); form = null; }
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-confirm]');
    if (button) { event.preventDefault(); form = button.closest('form'); text.textContent = button.dataset.confirm || 'Цю дію не можна скасувати.'; modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false'); return; }
    if (event.target.closest('[data-confirm-cancel]')) close();
  });
  ok.onclick = () => { if (form) { form.removeAttribute('data-confirm'); form.submit(); } close(); };
  document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
})();


/* Local image upload preview and multipart safety for existing editors. */
(() => {
  'use strict';
  if (window.__qsImageUploadPreviewBound) return;
  window.__qsImageUploadPreviewBound = true;
  const imageInput = input => {
    const accept = String(input.getAttribute('accept') || '').toLowerCase();
    const name = String(input.name || '').toLowerCase();
    return accept.includes('image') || /(?:image|picture|photo|avatar|thumbnail)/.test(name);
  };
  const revoke = preview => {
    if (preview?._objectUrl) {
      URL.revokeObjectURL(preview._objectUrl);
      preview._objectUrl = '';
    }
  };
  const showPreview = input => {
    if (!imageInput(input) || input.id === 'qs-background-file') return;
    const anchor = input.closest('label') || input;
    let preview = anchor.nextElementSibling;
    if (!preview || !preview.classList.contains('qs-upload-preview')) {
      preview = document.createElement('div');
      preview.className = 'qs-upload-preview';
      preview.hidden = true;
      anchor.insertAdjacentElement('afterend', preview);
    }
    revoke(preview);
    preview.replaceChildren();
    const file = input.files?.[0];
    if (!file) { preview.hidden = true; return; }
    preview.hidden = false;
    const caption = document.createElement('span');
    caption.className = 'qs-upload-preview__caption';
    caption.textContent = `${file.name} · ${(file.size / 1048576).toFixed(2)} МБ`;
    if (!String(file.type || '').startsWith('image/')) {
      caption.textContent += ' · файл не распознан как изображение';
      preview.append(caption);
      return;
    }
    const maxFileBytes = Math.max(1, Number(input.dataset.maxBytes) || 8 * 1024 * 1024);
    if (file.size > maxFileBytes) {
      caption.textContent += ` · превышен лимит ${(maxFileBytes / 1048576).toFixed(2)} МБ`;
      caption.classList.add('is-error');
      preview.append(caption);
      return;
    }
    const image = document.createElement('img');
    image.alt = 'Попередній перегляд завантаженого зображення';
    image.loading = 'lazy';
    preview._objectUrl = URL.createObjectURL(file);
    image.src = preview._objectUrl;
    preview.append(image, caption);
  };
  document.addEventListener('change', event => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file') return;
    const form = input.form;
    if (form) {
      form.method = 'post';
      form.enctype = 'multipart/form-data';
      form.setAttribute('enctype', 'multipart/form-data');
    }
    showPreview(input);
  }, true);
  // Some templates create upload fields dynamically. Keep their parent form in
  // multipart mode even when the field is inserted after page initialization.
  document.addEventListener('submit', event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.querySelector('input[type="file"]')) return;
    form.method = 'post';
    form.enctype = 'multipart/form-data';
    form.setAttribute('enctype', 'multipart/form-data');
  }, true);
  document.querySelectorAll('form input[type="file"]').forEach(input => {
    if (input.form) {
      input.form.method = 'post';
      input.form.enctype = 'multipart/form-data';
      input.form.setAttribute('enctype', 'multipart/form-data');
    }
  });
  window.addEventListener('pagehide', () => {
    document.querySelectorAll('.qs-upload-preview').forEach(revoke);
  }, { once: true });
})();


/* Shared local-image upload.
 * Images are uploaded immediately, then associated with the exact existing editor
 * field by a one-use token. The hidden token is attached as soon as upload succeeds
 * (not only during submit), so regular submits, requestSubmit(), form.submit(), and
 * FormData-based editors all retain the file-to-field association.
 */
(() => {
  'use strict';
  if (window.__qsSharedImageUploaderBound) return;
  window.__qsSharedImageUploaderBound = true;

  const maxDefault = Math.max(1, Number(document.body?.dataset.imageMaxBytes) || 8 * 1024 * 1024);
  const allowedMime = new Set(['image/jpeg', 'image/png', 'image/webp', 'image/gif']);
  const allowedExt = new Set(['jpg', 'jpeg', 'png', 'webp', 'gif']);
  const pending = new WeakMap();

  const tokenFieldKey = name => Array.from(new TextEncoder().encode(String(name || '')))
    .map(byte => byte.toString(16).padStart(2, '0')).join('');

  const isImageField = input => {
    const accept = String(input.getAttribute('accept') || '').toLowerCase();
    const name = String(input.name || '').toLowerCase();
    const imageAccept = accept.includes('image') || /\.(?:jpe?g|png|webp|gif)(?:[,;\s]|$)/.test(accept);
    return imageAccept || /(?:^|[_\[\]-])(image|picture|photo|avatar|thumbnail)(?:[_\[\]-]|$)/.test(name);
  };

  const isSpecialized = (input, form) => {
    if (!form) return true;
    if (input.id === 'qs-background-file' || input.name === 'background_file') return true;
    // These builders own their image upload flow. Letting the shared uploader
    // handle them too sends the same file twice and can stall the editor while
    // the parallel PHP requests contend for the session lock.
    if (['quiz-form', 'truefalse-form', 'matching-form', 'pairsBuilder'].includes(form.id)) return true;
    const accept = String(input.getAttribute('accept') || '').toLowerCase();
    if (accept.includes('audio') || accept.includes('video') || input.multiple) return true;
    return false;
  };

  const getPreview = input => {
    const anchor = input.closest('label') || input;
    let preview = anchor.nextElementSibling;
    if (!preview || !preview.classList.contains('qs-upload-preview')) {
      preview = document.createElement('div');
      preview.className = 'qs-upload-preview';
      preview.hidden = true;
      anchor.insertAdjacentElement('afterend', preview);
    }
    return preview;
  };

  const removeToken = input => {
    const hidden = input._qsUploadHidden;
    if (hidden?.isConnected) hidden.remove();
    input._qsUploadHidden = null;
    delete input.dataset.qsUploadToken;
    delete input.dataset.qsUploadPath;
  };

  const syncToken = input => {
    const token = input?.dataset?.qsUploadToken;
    const form = input?.form;
    if (!token || !form || !input.name) return;
    let hidden = input._qsUploadHidden;
    if (!hidden || !hidden.isConnected) {
      hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.dataset.qsUploadHidden = '1';
      const holder = input.closest('label') || input.parentElement || form;
      holder.appendChild(hidden);
      input._qsUploadHidden = hidden;
    }
    // Write only changed values: the form observer watches `name` attributes, and an
    // unconditional write re-triggers it forever (the main thread stalls).
    const wantedName = `qs_uploaded_images[${tokenFieldKey(input.name)}]`;
    if (hidden.name !== wantedName) hidden.name = wantedName;
    if (hidden.value !== token) hidden.value = token;
  };

  const syncFormTokens = form => {
    if (!(form instanceof HTMLFormElement)) return;
    form.querySelectorAll('input[type="file"]').forEach(input => {
      if (isImageField(input) && !isSpecialized(input, form)) syncToken(input);
    });
  };

  const showServerPreview = (input, data, file) => {
    const preview = getPreview(input);
    preview.replaceChildren();
    preview.hidden = false;
    const img = document.createElement('img');
    img.alt = 'Зображення завантажено на сервер';
    img.loading = 'lazy';
    img.src = data.url;
    img.addEventListener('error', () => {
      const note = document.createElement('span');
      note.className = 'qs-upload-preview__caption is-error';
      note.textContent = 'Файл збережено, але серверне прев’ю недоступне за отриманою адресою.';
      preview.append(note);
    }, { once: true });
    const caption = document.createElement('span');
    caption.className = 'qs-upload-preview__caption';
    caption.textContent = `✓ ${file.name} · завантажено на сервер`;
    preview.append(img, caption);
  };

  const showError = (input, message) => {
    const preview = getPreview(input);
    preview.hidden = false;
    let caption = preview.querySelector('.qs-upload-preview__caption');
    if (!caption) {
      caption = document.createElement('span');
      caption.className = 'qs-upload-preview__caption';
      preview.append(caption);
    }
    caption.classList.add('is-error');
    caption.textContent = message;
  };

  const upload = async input => {
    const form = input.form;
    const file = input.files?.[0];
    if (!file || !isImageField(input) || isSpecialized(input, form)) return null;
    removeToken(input);

    const maxBytes = Math.max(1, Number(input.dataset.maxBytes) || maxDefault);
    const extension = String(file.name || '').split('.').pop().toLowerCase();
    const mime = String(file.type || '').toLowerCase();
    if (file.size < 1) throw new Error('Обраний файл порожній.');
    if (file.size > maxBytes) throw new Error(`Файл завеликий: максимум ${(maxBytes / 1048576).toFixed(2)} МБ за лімітами хостингу.`);
    if (mime === 'image/heic' || mime === 'image/heif' || ['heic', 'heif'].includes(extension)) {
      throw new Error('Формати HEIC/HEIF поки не підтримуються. Збережіть фото на пристрої як JPG або PNG і повторіть завантаження.');
    }
    if (!(allowedMime.has(mime) || allowedExt.has(extension))) throw new Error('Підтримуються лише JPG, JPEG, PNG, WEBP та GIF.');

    const endpoint = document.body?.dataset.imageUploadUrl;
    if (!endpoint) throw new Error('Не налаштований маршрут завантаження зображень. Оновіть сторінку та спробуйте ще раз.');
    const csrf = document.body?.dataset.csrfToken || form.querySelector('input[name="csrf"]')?.value || '';
    if (!csrf) throw new Error('Сесія застаріла. Оновіть сторінку та спробуйте ще раз.');

    const body = new FormData();
    body.append('csrf', csrf);
    body.append('image', file, file.name);
    const wasDisabled = input.disabled;
    input.disabled = true;
    const preview = getPreview(input);
    preview.replaceChildren();
    preview.hidden = false;
    const progress = document.createElement('span');
    progress.className = 'qs-upload-preview__caption';
    progress.textContent = `Завантаження ${file.name}…`;
    preview.append(progress);

    const task = (async () => {
      const controller = new AbortController();
      const timeout = window.setTimeout(() => controller.abort(), 45000);
      const options = {
        method: 'POST', body, credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      };
      try {
        let response = await fetch(endpoint, options);
        let result = await response.json().catch(() => null);
        if (response.status === 419 && result?.csrf) {
          document.body.dataset.csrfToken = String(result.csrf);
          form.querySelectorAll('input[name=csrf]').forEach(node => { node.value = String(result.csrf); });
          body.set('csrf', String(result.csrf));
          response = await fetch(endpoint, options);
          result = await response.json().catch(() => null);
        }
        if (!result || !response.ok || !result.ok || !result.token || !result.path || !result.url) {
          const message = result?.error || (response.status === 413
            ? 'Файл перевищує ліміт PHP post_max_size на хостингу.'
            : `Сервер не прийняв зображення (HTTP ${response.status}).`);
          throw new Error(message);
        }
        input.dataset.qsUploadToken = result.token;
        input.dataset.qsUploadPath = result.path;
        // Bind the token immediately. Do not depend on a later submit event being fired.
        syncToken(input);
        showServerPreview(input, result, file);
        // The binary is already stored server-side; the final editor form submits only the token.
        input.value = '';
        return result;
      } catch (error) {
        if (error.name === 'AbortError') throw new Error('Завантаження зображення перервано через тайм-аут (45 секунд). Перевірте з’єднання та обмеження хостингу.');
        throw error;
      } finally {
        window.clearTimeout(timeout);
      }
    })();
    pending.set(input, task);
    try { return await task; }
    finally { input.disabled = wasDisabled; pending.delete(input); }
  };

  document.addEventListener('change', event => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file') return;
    const form = input.form;
    if (form) {
      form.method = 'post';
      form.enctype = 'multipart/form-data';
      form.setAttribute('enctype', 'multipart/form-data');
    }
    if (!isImageField(input) || isSpecialized(input, form)) return;
    upload(input).catch(error => {
      showError(input, `Не вдалося завантажити: ${error.message || 'невідома помилка'}. Файл залишено у полі; повторіть спробу або натисніть «Зберегти» для прямого завантаження.`);
      console.error('[QuizSpace image upload]', error);
    });
  }, true);

  // Catch dynamic row renumbering (letters, matching, cards, roulette) and keep the
  // existing server-side token bound to the current PHP file-field name.
  document.querySelectorAll('form').forEach(form => {
    const observer = new MutationObserver(records => {
      if (records.some(record => record.type === 'attributes' && record.attributeName === 'name')) syncFormTokens(form);
    });
    observer.observe(form, { attributes: true, subtree: true, attributeFilter: ['name'] });
    form.addEventListener('formdata', event => {
      form.querySelectorAll('input[type="file"]').forEach(input => {
        if (!isImageField(input) || isSpecialized(input, form) || !input.dataset.qsUploadToken || !input.name) return;
        event.formData.set(`qs_uploaded_images[${tokenFieldKey(input.name)}]`, input.dataset.qsUploadToken);
      });
    });
  });

  document.addEventListener('submit', event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    const imageInputs = [...form.querySelectorAll('input[type="file"]')].filter(input =>
      isImageField(input) && !isSpecialized(input, form)
    );
    const activeUploads = imageInputs.map(input => pending.get(input)).filter(Boolean);
    if (activeUploads.length) {
      event.preventDefault();
      Promise.all(activeUploads).then(() => {
        syncFormTokens(form);
        if (typeof form.requestSubmit === 'function') form.requestSubmit(event.submitter || undefined);
        else HTMLFormElement.prototype.submit.call(form);
      }).catch(error => {
        showError(imageInputs.find(input => input.files?.length) || imageInputs[0],
          `Завантаження не завершене: ${error?.message || 'помилка сервера'}. Натисніть «Зберегти» ще раз для прямої передачі файлу.`);
      });
      return;
    }
    syncFormTokens(form);
  }, true);

  // A few legacy editors call form.submit() directly, which bypasses submit events.
  // Synchronize token names immediately before the native submit in that case too.
  if (!HTMLFormElement.prototype.__qsTokenSubmitPatched) {
    const nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
      syncFormTokens(this);
      return nativeSubmit.call(this);
    };
    HTMLFormElement.prototype.__qsTokenSubmitPatched = true;
  }
})();
