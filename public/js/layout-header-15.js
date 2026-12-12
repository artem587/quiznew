/* QuizSpace user settings panel. Cache-busted from layout/header.php. */
(() => {
  'use strict';

  function initQuizSpaceSettings() {
    const root = document.documentElement;
    const panel = document.getElementById('qs-settings-panel');
    if (!panel || panel.dataset.initialized === '1') return;
    // Portal the fixed panel out of the sticky, blurred header. A backdrop-filter on
    // .top otherwise becomes the containing block for position:fixed and can clip it
    // or make it appear in an unexpected position on desktop/mobile.
    if (document.body && panel.parentElement !== document.body) document.body.appendChild(panel);
    panel.dataset.initialized = '1';
    panel.setAttribute('aria-hidden', panel.hidden ? 'true' : 'false');

    const close = document.getElementById('qs-settings-close');
    const theme = document.getElementById('qs-pref-theme');
    const language = document.getElementById('qs-pref-language');
    const picker = document.getElementById('qs-accent-color');
    const hex = document.getElementById('qs-accent-hex');
    const status = document.getElementById('qs-settings-status');
    let csrf = panel.dataset.csrf || '';
    const updateCsrf = value => { if (!value) return; csrf=String(value);panel.dataset.csrf=csrf;document.body.dataset.csrfToken=csrf;document.querySelectorAll('input[name=csrf]').forEach(node=>{node.value=csrf;}); };
    const saveUrl = panel.dataset.saveUrl || '';
    let saveQueue = Promise.resolve();
    let accentTimer = 0;
    let previewUrl = '';

    const say = (message, error = false) => {
      if (!status) return;
      status.textContent = message;
      status.classList.toggle('is-error', error);
    };
    const post = async (url, data = {}) => {
      if (!url) throw new Error('Не задано адресу збереження налаштувань.');
      const body = new FormData();
      body.append('csrf', csrf);
      Object.entries(data).forEach(([key, value]) => body.append(key, String(value)));
      const controller=new AbortController(),timeout=window.setTimeout(()=>controller.abort(),20000);
      let response,result;
      try {
        response = await fetch(url, {method:'POST',body,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'},signal:controller.signal});
        result = await response.json().catch(() => ({}));
        if(response.status===419&&result.csrf){updateCsrf(result.csrf);body.set('csrf',csrf);response=await fetch(url,{method:'POST',body,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'},signal:controller.signal});result=await response.json().catch(()=>({}));}
      } finally {window.clearTimeout(timeout);}
      if (!response.ok || !result.ok) throw new Error(result.error || `Помилка збереження (${response.status})`);
      if(result.csrf)updateCsrf(result.csrf);
      return result;
    };
    const queueSave = data => {
      saveQueue = saveQueue
        .catch(() => {})
        .then(() => post(saveUrl, data))
        .then(() => say('✓ Налаштування збережено'))
        .catch(error => say(error.message || 'Не вдалося зберегти налаштування', true));
      return saveQueue;
    };
    const applyUserBackground = enabled => {
      const body = document.body;
      if (!body) return false;
      if (!enabled) { body.classList.remove('has-user-background'); return true; }
      const source = (body.dataset.background || '').trim();
      if (!source) return false;
      try {
        const cleanSource = source.replace(/^\/+/, '');
        const localUploadPath = /^public\/uploads\/(?:backgrounds\/)?[a-f0-9]{32,36}\.(?:jpe?g|png|webp|gif)$/i.test(cleanSource);
        const localPath = (body.dataset.backgroundLocalPath || (localUploadPath ? cleanSource : '')).replace(/^\/+/, '');
        if (localPath) body.dataset.backgroundLocalPath = localPath;
        else body.dataset.backgroundLocalPath = '';
        const appBase = (body.dataset.appBasePath || '').replace(/\/+$/, '');
        let url;
        if (localPath) url = new URL((appBase || '') + '/' + localPath, location.origin);
        else {
          url = new URL(source, location.href);
          const sameHost = url.host === location.host;
          if (url.protocol !== 'https:' && !sameHost) return false;
          if (location.protocol === 'https:' && sameHost && url.protocol === 'http:') url.protocol = 'https:';
        }
        const safe = url.href.replace(/["\\\n\r]/g, '\\$&');
        const overlay = Math.max(0, Math.min(.85, Number(body.dataset.backgroundOverlay) || 0));
        body.style.setProperty('--qs-user-bg-image', `url("${safe}")`);
        const backgroundSize = body.dataset.backgroundSize || 'cover';
        body.style.setProperty('--qs-user-bg-size', backgroundSize === 'repeat' ? 'auto' : (backgroundSize === 'contain' ? 'contain' : 'cover'));
        body.style.setProperty('--qs-user-bg-repeat', backgroundSize === 'repeat' ? 'repeat' : 'no-repeat');
        const allowed = ['center center','center top','center bottom','left center','right center'];
        body.style.setProperty('--qs-user-bg-position', allowed.includes(body.dataset.backgroundPosition) ? body.dataset.backgroundPosition : 'center center');
        body.style.setProperty('--qs-user-bg-overlay', String(overlay));
        body.classList.add('has-user-background');
        return true;
      } catch (_) { return false; }
    };
    const applyTheme = value => {
      const media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
      const resolved = value === 'auto' ? (media?.matches ? 'dark' : 'light') : (value === 'image' ? 'dark' : value);
      root.dataset.theme = resolved;
      root.dataset.themePreference = value;
      document.body?.setAttribute('data-theme-preference', value);
      if (value === 'image') return applyUserBackground(true);
      applyUserBackground(false);
      return true;
    };
    const applyAccent = value => {
      if (!/^#[0-9a-f]{6}$/i.test(value)) return false;
      root.style.setProperty('--qs-accent', value);
      root.style.setProperty('--accent', value);
      const n = parseInt(value.slice(1), 16);
      root.style.setProperty('--qs-accent-rgb', `${n >> 16},${(n >> 8) & 255},${n & 255}`);
      return true;
    };
    const getVisibleSettingsAnchor = () => {
      const candidates = [document.getElementById('qs-profile-trigger')];
      return candidates.find(element => {
        if (!element || !element.getClientRects().length) return false;
        const style = window.getComputedStyle(element);
        return style.display !== 'none' && style.visibility !== 'hidden';
      }) || null;
    };
    const getSettingsTriggers = () => [
      document.getElementById('qs-menu-open-settings')
    ].filter(Boolean);
    const placePanel = () => {
      if (panel.hidden) return;
      const gap = 12;
      const viewportWidth = Math.max(160, document.documentElement.clientWidth || window.innerWidth);
      const viewportHeight = Math.max(220, window.innerHeight || document.documentElement.clientHeight);
      const anchor = getVisibleSettingsAnchor();
      const rect = anchor ? anchor.getBoundingClientRect() : null;

      // Measure a bounded panel first, then clamp both axes. This avoids the
      // settings panel spilling past the right/bottom edge on short screens.
      panel.style.setProperty('position', 'fixed', 'important');
      panel.style.setProperty('box-sizing', 'border-box', 'important');
      panel.style.setProperty('width', `min(420px, ${viewportWidth - gap * 2}px)`, 'important');
      panel.style.setProperty('max-width', `${viewportWidth - gap * 2}px`, 'important');
      panel.style.setProperty('max-height', `${viewportHeight - gap * 2}px`, 'important');
      panel.style.setProperty('overflow-y', 'auto', 'important');
      panel.style.setProperty('left', `${gap}px`, 'important');
      panel.style.setProperty('right', 'auto', 'important');
      panel.style.setProperty('top', `${gap}px`, 'important');

      const panelRect = panel.getBoundingClientRect();
      const panelWidth = Math.min(panelRect.width || Math.min(420, viewportWidth - gap * 2), viewportWidth - gap * 2);
      const panelHeight = Math.min(panelRect.height || viewportHeight - gap * 2, viewportHeight - gap * 2);

      let left = rect ? rect.right - panelWidth : viewportWidth - panelWidth - gap;
      left = Math.max(gap, Math.min(left, viewportWidth - panelWidth - gap));

      let top = rect ? rect.bottom + 8 : 72;
      if (top + panelHeight > viewportHeight - gap) {
        const above = rect ? rect.top - panelHeight - 8 : viewportHeight - panelHeight - gap;
        top = above >= gap ? above : viewportHeight - panelHeight - gap;
      }
      top = Math.max(gap, Math.min(top, viewportHeight - panelHeight - gap));

      panel.style.setProperty('left', `${Math.round(left)}px`, 'important');
      panel.style.setProperty('right', 'auto', 'important');
      panel.style.setProperty('top', `${Math.round(top)}px`, 'important');
    };
    const setOpen = open => {
      panel.hidden = !open;
      panel.setAttribute('aria-hidden', open ? 'false' : 'true');
      panel.style.removeProperty('display');
      getSettingsTriggers().forEach(trigger => {
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        trigger.classList.toggle('is-open', open);
      });
      if (open) {
        window.requestAnimationFrame(() => {
          placePanel();
          theme?.focus({ preventScroll: true });
        });
      }
    };
    window.addEventListener('resize', placePanel, { passive: true });
    window.addEventListener('scroll', placePanel, { passive: true });
    // The header keeps an inline fallback for cached/offline pages. Replace it with
    // this initialized implementation so the inline click also uses responsive placement.
    window.qsToggleSettings = (button, event) => {
      if (event) { event.preventDefault(); event.stopPropagation(); }
      setOpen(panel.hidden);
      return false;
    };

    // Preferences are opened from the Settings item in the account dropdown.
    panel.addEventListener('click', event => event.stopPropagation());
    close?.addEventListener('click', event => { event.preventDefault(); setOpen(false); });
    document.addEventListener('click', event => {
      const clickedSettingsTrigger = getSettingsTriggers().some(trigger =>
        trigger === event.target || trigger.contains(event.target)
      );
      if (!panel.hidden && !panel.contains(event.target) && !clickedSettingsTrigger) setOpen(false);
    });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && !panel.hidden) {
        setOpen(false);
        getVisibleSettingsAnchor()?.focus({ preventScroll: true });
      }
    });

    let lastTheme = theme?.value || 'auto';
    // Shared bridge for the Wikimedia picker and local-file uploader.
    window.qsApplySavedBackground = source => {
      const path = String(source || panel.dataset.backgroundPath || '').trim();
      if (!path || !document.body) return false;
      try {
        panel.dataset.backgroundPath = path;
        const cleanPath = path.replace(/^\/+/, '');
        const isLocalUpload = /^public\/uploads\/(?:backgrounds\/)?[a-f0-9]{32,36}\.(?:jpe?g|png|webp|gif)$/i.test(cleanPath);
        if (isLocalUpload) document.body.dataset.backgroundLocalPath = cleanPath;
        else document.body.dataset.backgroundLocalPath = '';
        const appBase = (document.body.dataset.appBasePath || '').replace(/\/+$/, '');
        let absolute;
        if (isLocalUpload) absolute = new URL((appBase || '') + '/' + cleanPath, location.origin);
        else absolute = new URL(path, location.href);
        if (location.protocol === 'https:' && absolute.host === location.host && absolute.protocol === 'http:') absolute.protocol = 'https:';
        document.body.dataset.background = absolute.href;
        document.body.dataset.backgroundSize = document.getElementById('qs-background-size')?.value || 'cover';
        document.body.dataset.backgroundPosition = document.getElementById('qs-background-position')?.value || 'center center';
        document.body.dataset.backgroundOverlay = String(Number(document.getElementById('qs-background-overlay')?.value ?? 32) / 100);
        if (theme) theme.value = 'image';
        lastTheme = 'image';
        applyTheme('image');
        return document.body.classList.contains('has-user-background');
      } catch (_) { return false; }
    };
    if (theme) {
      if (lastTheme === 'image' && !panel.dataset.backgroundPath) { theme.value = 'auto'; lastTheme = 'auto'; }
      applyTheme(lastTheme);
    }
    theme?.addEventListener('change', () => {
      const value = theme.value;
      if (value === 'image' && !panel.dataset.backgroundPath) {
        theme.value = lastTheme;
        applyTheme(lastTheme);
        say('Спочатку виберіть або завантажте фонове зображення нижче, натисніть «Зберегти фон», а потім тему «Зображення».', true);
        document.getElementById('qs-background-file')?.focus();
        return;
      }
      const applied = applyTheme(value);
      if (value === 'image' && !applied) {
        theme.value = lastTheme;
        applyTheme(lastTheme);
        say('Не вдалося завантажити фонове зображення. Виберіть його знову або завантажте власний файл.', true);
        return;
      }
      lastTheme = value;
      queueSave({ theme: value });
    });
    const systemTheme = window.matchMedia?.('(prefers-color-scheme: dark)');
    if (systemTheme) {
      const updateSystemTheme = () => { if (theme?.value === 'auto') applyTheme('auto'); };
      if (systemTheme.addEventListener) systemTheme.addEventListener('change', updateSystemTheme);
      else systemTheme.addListener?.(updateSystemTheme);
    }
    if (picker) {
      applyAccent(picker.value);
      picker.addEventListener('input', () => {
        const value = picker.value.toLowerCase();
        if (hex) hex.value = value;
        applyAccent(value);
        clearTimeout(accentTimer);
        accentTimer = window.setTimeout(() => queueSave({ accent: value }), 400);
      });
    }
    hex?.addEventListener('change', () => {
      const value = hex.value.trim().toLowerCase();
      if (!applyAccent(value)) { say('Введіть колір у форматі #6558e8', true); return; }
      if (picker) picker.value = value;
      queueSave({ accent: value });
    });

    language?.addEventListener('change', async () => {
      const value = language.value;
      say('Зберігаємо мову…');
      try {
        await post(saveUrl, { language: value });
        const cookie = value === 'uk' ? '/uk/uk' : `/uk/${value}`;
        document.cookie = `googtrans=${cookie}; path=/; SameSite=Lax`;
        document.cookie = `googtrans=${cookie}; path=/; domain=.${location.hostname}; SameSite=Lax`;
        say('Мову збережено. Оновлюємо інтерфейс…');
        location.reload();
      } catch (error) { say(error.message, true); }
    });

    const fileInput = document.getElementById('qs-background-file');
    const preview = document.getElementById('qs-background-preview');
    const size = document.getElementById('qs-background-size');
    const position = document.getElementById('qs-background-position');
    const overlay = document.getElementById('qs-background-overlay');
    const overlayValue = document.getElementById('qs-overlay-value');
    const fileNameLabel = document.getElementById('qs-background-file-name');
    const cancelFileButton = document.getElementById('qs-background-cancel-file');
    const backgroundUrlInput = document.getElementById('qs-background-url');
    const applyUrlButton = document.getElementById('qs-background-apply-url');
    const updatePreview = () => {
      if (preview) {
        preview.style.backgroundSize = size?.value === 'repeat' ? 'auto' : (size?.value || 'cover');
        preview.style.backgroundRepeat = size?.value === 'repeat' ? 'repeat' : 'no-repeat';
        preview.style.backgroundPosition = position?.value || 'center center';
        preview.style.setProperty('--preview-overlay', String(Number(overlay?.value || 32) / 100));
      }
      if (overlayValue && overlay) overlayValue.textContent = `${overlay.value}%`;
    };
    const restoreSavedPreview = () => {
      if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = ''; }
      if (preview) {
        const saved = document.body?.dataset.background || '';
        preview.style.backgroundImage = saved ? `url(${JSON.stringify(saved)})` : 'none';
        updatePreview();
      }
    };
    fileInput?.addEventListener('change', () => {
      const file = fileInput.files?.[0];
      if (!file) {
        if (fileNameLabel) fileNameLabel.textContent = 'Файл не вибрано';
        if (cancelFileButton) cancelFileButton.hidden = true;
        restoreSavedPreview();
        return;
      }
      if (backgroundUrlInput) backgroundUrlInput.value = '';
      if (fileNameLabel) fileNameLabel.textContent = file.name;
      const extension = String(file.name || '').split('.').pop().toLowerCase();
      const accepted = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
      const maxFileBytes = Math.max(1, Number(fileInput.dataset.maxBytes) || 8 * 1024 * 1024);
      const validMime = accepted.includes(String(file.type || '').toLowerCase());
      const validExtension = ['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(extension);
      if ((!validMime && !validExtension) || file.size > maxFileBytes || file.size <= 0) {
        fileInput.value = '';
        if (fileNameLabel) fileNameLabel.textContent = 'Файл не вибрано';
        if (cancelFileButton) cancelFileButton.hidden = true;
        restoreSavedPreview();
        say(['heic','heif'].includes(extension) || ['image/heic','image/heif'].includes(String(file.type||'').toLowerCase()) ? 'Формати HEIC/HEIF поки не підтримуються. Збережіть фото як JPG або PNG.' : `Оберіть JPG, JPEG, PNG, WEBP або GIF розміром до ${(maxFileBytes / 1048576).toFixed(2)} МБ за лімітами цього хостингу.`, true);
        return;
      }
      if (!preview) { say('Не знайдено область попереднього перегляду фону.', true); return; }
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = URL.createObjectURL(file);
      preview.style.backgroundImage = `url(${JSON.stringify(previewUrl)})`;
      if (cancelFileButton) cancelFileButton.hidden = false;
      updatePreview();
      say('Файл вибрано. Перевірте попередній перегляд і натисніть «Зберегти фон».');
    });
    cancelFileButton?.addEventListener('click', () => {
      if (fileInput) fileInput.value = '';
      if (fileNameLabel) fileNameLabel.textContent = 'Файл не вибрано';
      cancelFileButton.hidden = true;
      restoreSavedPreview();
      say('Вибір локального файлу скасовано. Поточний фон не змінено.');
    });
    [size, position, overlay].forEach(control => {
      control?.addEventListener('input', updatePreview);
      control?.addEventListener('change', updatePreview);
    });
    updatePreview();

    document.getElementById('qs-background-save')?.addEventListener('click', async () => {
      const file = fileInput?.files?.[0];
      if (!file && !panel.dataset.backgroundPath) { say('Спочатку виберіть зображення фону.', true); return; }
      const backgroundSettings = {
        background_size: size?.value || 'cover',
        background_position: position?.value || 'center center',
        background_overlay: Number(overlay?.value || 32) / 100
      };
      say(file ? 'Завантажуємо файл і зберігаємо оформлення…' : 'Зберігаємо оформлення…');
      const saveButton = document.getElementById('qs-background-save');
      if (saveButton) saveButton.disabled = true;
      try {
        if (file) {
          // Send the image and appearance values together. This avoids a partial save
          // where appearance changed but the upload failed on shared hosting.
          const body = new FormData();
          body.append('csrf', csrf);
          body.append('background_file', file, file.name);
          Object.entries(backgroundSettings).forEach(([key, value]) => body.append(key, String(value)));
          const controller=new AbortController(),timeout=window.setTimeout(()=>controller.abort(),45000);
          let response,result;
          try {
            response = await fetch(panel.dataset.backgroundUrl, {method:'POST',body,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'},signal:controller.signal});
            result = await response.json().catch(() => ({}));
            if(response.status===419&&result.csrf){updateCsrf(result.csrf);body.set('csrf',csrf);response=await fetch(panel.dataset.backgroundUrl,{method:'POST',body,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'},signal:controller.signal});result=await response.json().catch(()=>({}));}
          } finally {window.clearTimeout(timeout);}
          if(result.csrf)updateCsrf(result.csrf);
          if (!response.ok || !result.ok) throw new Error(result.error || (response.status===413?'Файл перевищує ліміт розміру на хостингу.':`Не вдалося завантажити фон (${response.status})`));
          panel.dataset.backgroundPath = result.path || '';
          const savedBackgroundUrl=result.url||result.path||'';
          if (!window.qsApplySavedBackground(savedBackgroundUrl)) throw new Error('Файл завантажено, але браузер не зміг застосувати фон. Оновіть сторінку.');
          if (preview) preview.style.backgroundImage = `url(${JSON.stringify(document.body.dataset.background || result.path || '')})`;
          const removeButton = document.getElementById('qs-background-remove');
          if (removeButton) removeButton.disabled = false;
          if (fileNameLabel) fileNameLabel.textContent = `${file.name} — завантажено`;
          if (fileInput) fileInput.value = '';
          if (cancelFileButton) cancelFileButton.hidden = true;
          if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = ''; }
        } else {
          await post(saveUrl, backgroundSettings);
          if (theme?.value === 'image' && panel.dataset.backgroundPath) {
            if (!window.qsApplySavedBackground(panel.dataset.backgroundPath)) throw new Error('Не вдалося оновити відображення фону.');
          }
        }
        say('✓ Фон збережено та застосовано');
      } catch (error) {
        say(error.message || 'Не вдалося зберегти фон.', true);
      } finally {
        if (saveButton) saveButton.disabled = false;
      }
    });

    // Allow a direct HTTPS image URL (including CDN links whose path has no file extension).
    // The browser verifies the response as an actual image before persisting the URL.
    const verifyRemoteImage = source => new Promise((resolve, reject) => {
      const image = new Image();
      const timeout = window.setTimeout(() => { image.src = ''; reject(new Error('Зображення не завантажилося вчасно.')); }, 12000);
      image.onload = () => { window.clearTimeout(timeout); resolve(source); };
      image.onerror = () => { window.clearTimeout(timeout); reject(new Error('Посилання не веде на доступне зображення. Вставте пряме посилання на файл.')); };
      image.src = source;
      if (image.complete && image.naturalWidth > 0) { window.clearTimeout(timeout); resolve(source); }
    });
    applyUrlButton?.addEventListener('click', async event => {
      event.preventDefault();
      const rawUrl = String(backgroundUrlInput?.value || '').trim();
      if (!rawUrl) { say('Вставте пряме посилання на зображення.', true); backgroundUrlInput?.focus(); return; }
      let remoteUrl;
      try {
        const parsed = new URL(rawUrl);
        const hostname = parsed.hostname.toLowerCase().replace(/^\[|\]$/g, '');
        const privateIp = hostname === '::1' || hostname === '::' || /^127\./.test(hostname)
          || /^10\./.test(hostname) || /^192\.168\./.test(hostname)
          || /^169\.254\./.test(hostname) || /^172\.(1[6-9]|2[0-9]|3[01])\./.test(hostname)
          || /^(fc|fd|fe80:)/i.test(hostname);
        if (parsed.protocol !== 'https:' || parsed.username || parsed.password || parsed.hash
          || hostname === 'localhost' || hostname.endsWith('.local') || hostname.endsWith('.internal') || privateIp) {
          throw new Error('Потрібне пряме публічне посилання HTTPS без логіна, пароля та фрагмента.');
        }
        remoteUrl = parsed.href;
      } catch (error) {
        say(error.message || 'Некоректне посилання.', true);
        backgroundUrlInput?.focus();
        return;
      }
      applyUrlButton.disabled = true;
      say('Перевіряємо зображення за посиланням…');
      try {
        await verifyRemoteImage(remoteUrl);
        const attribution = { title: 'Зображення за прямим посиланням', page_url: remoteUrl, artist: '', credit: '', license: '', license_url: '' };
        const result = await post(panel.dataset.backgroundSetUrl, {
          background_url: remoteUrl,
          background_size: size?.value || 'cover',
          background_position: position?.value || 'center center',
          background_overlay: Number(overlay?.value || 32) / 100,
          background_attribution: JSON.stringify(attribution)
        });
        const savedPath = result.path || remoteUrl;
        panel.dataset.backgroundPath = savedPath;
        if (!window.qsApplySavedBackground(savedPath)) throw new Error('Посилання збережено, але зображення не вдалося застосувати.');
        if (preview) preview.style.backgroundImage = `url(${JSON.stringify(document.body.dataset.background || savedPath)})`;
        const removeButton = document.getElementById('qs-background-remove');
        if (removeButton) removeButton.disabled = false;
        if (fileInput) fileInput.value = '';
        if (fileNameLabel) fileNameLabel.textContent = 'Використовується зображення за посиланням';
        say('✓ Зображення за посиланням збережено та застосовано.');
      } catch (error) {
        say(error.message || 'Не вдалося застосувати зображення за посиланням.', true);
      } finally {
        applyUrlButton.disabled = false;
      }
    });
    backgroundUrlInput?.addEventListener('keydown', event => {
      if (event.key === 'Enter') { event.preventDefault(); applyUrlButton?.click(); }
    });

    document.getElementById('qs-background-remove')?.addEventListener('click', async () => {
      if (!confirm('Повернути стандартний фон сайту?')) return;
      try {
        await post(panel.dataset.removeBackgroundUrl, {});
        panel.dataset.backgroundPath = '';
        if (document.body) { document.body.dataset.background = ''; document.body.dataset.backgroundLocalPath = ''; }
        if (theme) { theme.value = 'auto'; lastTheme = 'auto'; applyTheme('auto'); }
        if (preview) preview.style.backgroundImage = 'none';
        if (fileInput) fileInput.value = '';
        if (fileNameLabel) fileNameLabel.textContent = 'Файл не вибрано';
        if (backgroundUrlInput) backgroundUrlInput.value = '';
        say('Стандартний фон відновлено');
      } catch (error) { say(error.message, true); }
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initQuizSpaceSettings, { once: true });
  else initQuizSpaceSettings();
})();
