<!doctype html>
<html lang="<?=e($preferences['language']??'uk')?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-WDV01TDZC3"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-WDV01TDZC3');
</script>
<?php
$isPublicHome = (($GLOBALS['action'] ?? '') === 'home' && empty($me));
$backgroundAttribution = json_decode((string)($preferences['background_attribution'] ?? ''), true);
if (!is_array($backgroundAttribution)) $backgroundAttribution = [];
$backgroundSourceUrl = (string)($backgroundAttribution['page_url'] ?? '');
$backgroundSourceParts = $backgroundSourceUrl !== '' ? parse_url($backgroundSourceUrl) : false;
if (!is_array($backgroundSourceParts) || !is_safe_remote_image_url($backgroundSourceUrl)) $backgroundSourceUrl = '';
$backgroundLicenseUrl = (string)($backgroundAttribution['license_url'] ?? '');
$backgroundLicenseParts = $backgroundLicenseUrl !== '' ? parse_url($backgroundLicenseUrl) : false;
if (!is_array($backgroundLicenseParts) || strtolower((string)($backgroundLicenseParts['scheme'] ?? '')) !== 'https') $backgroundLicenseUrl = '';
$qsIniBytes = static function ($value): int {
    $value = trim((string)$value);
    if ($value === '') return 0;
    $unit = strtolower(substr($value, -1));
    $bytes = (float)$value;
    if ($unit === 'g' || $unit === 'm' || $unit === 'k') $bytes *= 1024;
    if ($unit === 'g' || $unit === 'm') $bytes *= 1024;
    if ($unit === 'g') $bytes *= 1024;
    return (int)$bytes;
};
$qsUploadMaxBytes = 8 * 1024 * 1024;
$qsPhpUploadLimit = $qsIniBytes(ini_get('upload_max_filesize'));
$qsPhpPostLimit = $qsIniBytes(ini_get('post_max_size'));
if ($qsPhpUploadLimit > 0) $qsUploadMaxBytes = min($qsUploadMaxBytes, $qsPhpUploadLimit);
// Reserve multipart headers and small form fields so post_max_size does not
// silently discard the whole request at the exact advertised file size.
if ($qsPhpPostLimit > 0) $qsUploadMaxBytes = min($qsUploadMaxBytes, max(1, $qsPhpPostLimit - 128 * 1024));
?>
<title><?= $isPublicHome ? 'QuizSpace — навчання, тести та інтерактивні вправи' : e(env('APP_NAME','QuizSpace')).' — інтерактивна освітня платформа' ?></title>
<meta name="description" content="QuizSpace — освітня платформа для створення онлайн-тестів, карток і інтерактивних вправ. Викладайте, призначайте завдання та відстежуйте результати учнів.">
<meta name="robots" content="<?= $isPublicHome ? 'index,follow' : 'noindex,nofollow' ?>">
<?php if ($isPublicHome): ?>
<link rel="canonical" href="<?=e(base_url())?>/">
<meta property="og:type" content="website"><meta property="og:site_name" content="QuizSpace">
<meta property="og:title" content="QuizSpace — навчання, тести та інтерактивні вправи">
<meta property="og:description" content="Створюйте онлайн-тести, картки й інтерактивні вправи для учнів та керуйте навчанням в одному місці.">
<meta property="og:url" content="<?=e(base_url())?>/">
<meta name="twitter:card" content="summary"><meta name="twitter:title" content="QuizSpace — інтерактивна освітня платформа">
<meta name="twitter:description" content="Онлайн-тести, англійська лексика, навчальні картки та ігрові вправи для класу.">
<?php endif; ?>
<script>(function(){var t=<?=json_encode($preferences['theme']??'auto')?>;function apply(){var m=t==='auto'?(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'):(t==='image'?'dark':t);document.documentElement.dataset.theme=m;document.documentElement.dataset.themePreference=t;}try{apply();if(t==='auto'&&window.matchMedia){var mq=window.matchMedia('(prefers-color-scheme: dark)');if(mq.addEventListener)mq.addEventListener('change',apply);else mq.addListener(apply);}}catch(e){document.documentElement.dataset.theme='light';}})();</script>
  <link rel="stylesheet" href="<?=e(base_url())?>/public/css/style.css?v=20261211-closedcards-points-01">
  <link rel="stylesheet" href="<?=e(base_url())?>/public/css/quizspace-polish.css?v=20261212-01">
<?php if(($GLOBALS['action']??'')==='live-player'): ?>
  <link rel="stylesheet" href="<?=e(base_url())?>/public/css/live-player-parity.css?v=20261211-02">
<?php endif; ?>
  <link rel="stylesheet" href="<?=e(base_url())?>/public/css/quizspace-refresh.css?v=4">
  <link rel="stylesheet" href="<?=e(base_url())?>/public/css/quizspace-contrast.css?v=20261211-03">
  <link rel="stylesheet" href="<?=e(base_url())?>/public/css/arcade-playful.css?v=20261212-01">
  <link rel="stylesheet" href="<?=e(base_url())?>/public/css/auth-social.css?v=20261211-02">
  <?php $qsRefreshVer = '4'; ?>
<style>/* Google Translate */
.goog-te-banner-frame.skiptranslate{display:none!important}body{top:0!important}.goog-te-gadget{font-family:inherit!important;font-size:0!important}.goog-te-gadget .goog-te-combo{font:600 12px Inter,Segoe UI,Arial,sans-serif!important;color:var(--ink);background:var(--surface-soft);border:1px solid var(--line);border-radius:5px;padding:8px 30px 8px 10px;outline:none;cursor:pointer;max-width:170px}.goog-logo-link,.goog-te-gadget span{display:none!important}.translate-wrap{display:flex;align-items:center;gap:7px;margin-left:auto}.translate-label{font-size:12px;color:var(--muted)}.translate-icon{font-size:14px}</style>
<script>
/* Protect standalone letters/one-character answers from Google Translate (e.g. Cyrillic «о» -> “about”).
   Only isolated one-letter text nodes and exercise-content nodes are excluded; navigation and UI remain translatable. */
(function(){
  'use strict';
  const protectedSelectors='.quiz-question-prompt,.qa-question-pane h3,.qa-choice-list,.letters-clue,.letters-tile,.matching-card,.matching-pair,.fill-sentence,.fill-option,.sq-item .sq-bank,.sq-item .sq-answer,.flashcard-front,.flashcard-back,.flashcard-text,[data-preserve-text]';
  const blocked='script,style,noscript,textarea,input,select,option,[translate="no"],.notranslate';
  function markElement(el){
    if(!el||el.nodeType!==1)return;
    if(el.matches(protectedSelectors)){el.classList.add('notranslate');el.setAttribute('translate','no');return;}
    if(el.matches(blocked)||el.closest(blocked))return;
    el.querySelectorAll?.(protectedSelectors).forEach(x=>{x.classList.add('notranslate');x.setAttribute('translate','no');});
  }
  function protectText(node){
    if(!node||node.nodeType!==3)return;
    const raw=node.nodeValue||'';
    if(!/^\s*\p{L}\s*$/u.test(raw))return;
    const parent=node.parentElement;
    if(!parent||parent.closest(blocked))return;
    const span=document.createElement('span');span.className='notranslate';span.setAttribute('translate','no');span.textContent=raw;
    node.replaceWith(span);
  }
  function scan(root){
    if(!root)return;
    if(root.nodeType===3){protectText(root);return;}
    if(root.nodeType!==1&&root.nodeType!==9)return;
    markElement(root);
    const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
    const nodes=[];while(walker.nextNode())nodes.push(walker.currentNode);
    nodes.forEach(protectText);
  }
  /* Install before the deferred Google Translate script can scan the document. */
  const root=document.documentElement;
  scan(root);
  const observer=new MutationObserver(records=>records.forEach(record=>record.addedNodes.forEach(node=>scan(node))));
  observer.observe(root,{childList:true,subtree:true});
  if(document.body)scan(document.body);
})();
</script>
<script defer src="<?=e(base_url().'/public/js/layout-header-13.js?v=20261205-06')?>"></script>
<script src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit" defer></script>
</head>
<body data-role="<?=e($me['role']??'guest')?>" data-image-upload-url="<?=e(url('image-upload'))?>" data-csrf-token="<?=e(csrf())?>" data-image-max-bytes="<?= (int)$qsUploadMaxBytes ?>"
  data-background="<?=e(!empty($preferences['background_path']) ? asset_url($preferences['background_path']) : '')?>"
  data-background-local-path="<?=e(!empty($preferences['background_path']) && preg_match('~^public/uploads/(?:backgrounds/)?[a-f0-9]{32,36}\.(?:jpg|jpeg|png|webp|gif)$~i', (string)$preferences['background_path']) ? $preferences['background_path'] : '')?>"
  data-app-base-path="<?=e((string)(parse_url(base_url(), PHP_URL_PATH) ?: ''))?>"
  data-background-size="<?=e($preferences['background_size']??'cover')?>"
  data-background-position="<?=e($preferences['background_position']??'center center')?>"
  data-background-overlay="<?=e($preferences['background_overlay']??'0.32')?>"
  data-theme-preference="<?=e($preferences['theme']??'auto')?>"
  class="<?= $isPublicHome ? 'qs-landing-page' : (($GLOBALS['action']??'')==='live-player'?'live-player-mode':'') ?>">
<script>
/* Apply user backgrounds through CSS variables so they remain visible on mobile Safari,
   Android browsers and desktop without relying on background-attachment: fixed. */
(function(){
  const body=document.body;
  const source=(body?.dataset.background||'').trim();
  if(!body||!source||body.dataset.themePreference!=='image')return;
  try{
    const localPath=(body.dataset.backgroundLocalPath||'').replace(/^\/+/, '');
    const appBase=(body.dataset.appBasePath||'').replace(/\/+$/, '');
    let url;
    if(localPath) url=new URL((appBase||'')+'/'+localPath,location.origin);
    else {
      url=new URL(source,location.href);
      const sameHost=url.host===location.host;
      if(url.protocol!=='https:'&&!sameHost)return;
      if(location.protocol==='https:'&&sameHost&&url.protocol==='http:')url.protocol='https:';
    }
    const safe=url.href.replace(/["\\\n\r]/g,'\\$&');
    const overlay=Math.max(0,Math.min(.85,Number(body.dataset.backgroundOverlay)||0));
    body.style.setProperty('--qs-user-bg-image',`url("${safe}")`);
    const backgroundSize=body.dataset.backgroundSize||'cover';
    body.style.setProperty('--qs-user-bg-size',backgroundSize==='repeat'?'auto':(backgroundSize==='contain'?'contain':'cover'));
    body.style.setProperty('--qs-user-bg-repeat',backgroundSize==='repeat'?'repeat':'no-repeat');
    const allowed=['center center','center top','center bottom','left center','right center'];
    body.style.setProperty('--qs-user-bg-position',allowed.includes(body.dataset.backgroundPosition)?body.dataset.backgroundPosition:'center center');
    body.style.setProperty('--qs-user-bg-overlay',String(overlay));
    body.classList.add('has-user-background');
  }catch(_){/* Keep the normal theme background if a saved image URL is invalid. */}
})();
</script>
<header class="top qs-app-header">
  <a class="brand" href="<?= $isPublicHome ? e(url()) : e(url('home')) ?>"><span class="logo" aria-hidden="true">Q</span><span>QuizSpace</span></a>
  <?php if($me): ?>
    <nav class="qs-main-nav" aria-label="Головна навігація">
      <a class="qs-main-nav__link" href="<?=e(url('home'))?>">Головне</a>
      <?php if(($me['role'] ?? '') === 'admin'): ?>
        <a class="qs-main-nav__link" href="<?=e(url('admin/teachers'))?>">Вчителі</a>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
  <?php if($me): ?>
  <div class="qs-settings-wrap">
    <section class="qs-settings-panel" id="qs-settings-panel" hidden aria-label="Налаштування інтерфейсу"
      data-save-url="<?=e(url('user-settings-save'))?>"
      data-background-url="<?=e(url('user-background-upload'))?>"
      data-background-set-url="<?=e(url('user-background-set-url'))?>"
      data-remove-background-url="<?=e(url('user-background-remove'))?>"
      data-csrf="<?=e(csrf())?>"
      data-background-path="<?=e($preferences['background_path']??'')?>">
      <div class="qs-settings-panel__head"><strong>Налаштування</strong><button type="button" class="icon-btn" id="qs-settings-close" aria-label="Закрити">×</button></div>
      <label>Тема оформлення<select id="qs-pref-theme"><option value="auto" <?=($preferences['theme']??'auto')==='auto'?'selected':''?>>Автоматично</option><option value="light" <?=($preferences['theme']??'')==='light'?'selected':''?>>Світла</option><option value="dark" <?=($preferences['theme']??'')==='dark'?'selected':''?>>Темна</option><option value="image" <?=($preferences['theme']??'')==='image'?'selected':''?>>Зображення</option></select></label>
      <label>Мова інтерфейсу<select id="qs-pref-language"><option value="uk" <?=($preferences['language']??'uk')==='uk'?'selected':''?>>Українська</option><option value="ru" <?=($preferences['language']??'')==='ru'?'selected':''?>>Русский</option><option value="en" <?=($preferences['language']??'')==='en'?'selected':''?>>English</option></select></label>
      <div class="qs-settings-color"><label for="qs-accent-color">Основний колір кнопок</label><div><input id="qs-accent-color" type="color" value="<?=e($preferences['accent']??'#6558e8')?>"><input id="qs-accent-hex" type="text" value="<?=e($preferences['accent']??'#6558e8')?>" aria-label="HEX кольору"></div></div>
      <div class="qs-settings-background"><strong>Фонове зображення</strong>
        <div class="qs-background-file-picker"><label for="qs-background-file" class="qs-background-file-label">Виберіть зображення з пристрою</label><input id="qs-background-file" class="qs-background-file-input" name="background_file" type="file" data-max-bytes="<?= (int)$qsUploadMaxBytes ?>" accept="image/*" aria-describedby="qs-background-file-help"><span id="qs-background-file-name" class="muted">Файл не вибрано</span><button type="button" class="btn ghost small" id="qs-background-cancel-file" hidden>Скасувати вибір</button></div>
        <p id="qs-background-file-help" class="muted">JPG, JPEG, PNG, WEBP або GIF, до <?=e(rtrim(rtrim(number_format($qsUploadMaxBytes/1048576,2,'.',''),'0'),'.'))?> МБ за поточними лімітами хостингу. Після вибору перегляньте прев’ю та натисніть «Зберегти фон».</p>
        <div class="qs-background-link-row"><label for="qs-background-url">Або вставте пряме посилання на зображення</label><input id="qs-background-url" type="url" inputmode="url" placeholder="https://example.com/image.jpg" autocomplete="url"><button type="button" class="btn ghost small" id="qs-background-apply-url">Застосувати за посиланням</button></div>
        <div class="media-search" data-media-search data-media-purpose="background"><button type="button" class="btn ghost small wikimedia-search-btn" data-media-open aria-expanded="false">⌕ Знайти на Wikimedia Commons</button><div class="media-search-panel" hidden role="region" aria-label="Пошук фонового зображення"><div class="media-search-panel__title"><b>Пошук фонового зображення</b><span class="media-search-badge">Wikimedia Commons</span></div><div class="inline-form"><input type="search" data-media-query placeholder="Пошук фону на Wikimedia Commons" aria-label="Пошук фону на Wikimedia Commons"><button type="button" class="btn primary small" data-media-search-button>Шукати</button></div><div class="media-search-results" data-media-results aria-live="polite"><p class="muted">Введіть пошуковий запит, щоб переглянути доступні зображення.</p></div><p class="muted">Натисніть на квадратне зображення або «Встановити як фон». Авторство й ліцензія відкриваються окремо.</p></div></div><div id="qs-background-preview" class="qs-background-preview" style="<?php if(!empty($preferences['background_path'])) echo 'background-image:url('.e(asset_url($preferences['background_path'])).')'; ?>"></div>
        <?php if($backgroundAttribution && ($backgroundSourceUrl || !empty($backgroundAttribution['artist']) || !empty($backgroundAttribution['license']))): ?>
          <p class="muted qs-background-credit" id="qs-background-credit">Джерело: <?php if($backgroundSourceUrl): ?><a href="<?=e($backgroundSourceUrl)?>" target="_blank" rel="noopener noreferrer"><?=e($backgroundAttribution['title']??'Wikimedia Commons')?></a><?php else: ?><?=e($backgroundAttribution['title']??'Wikimedia Commons')?><?php endif; ?><?php if(!empty($backgroundAttribution['artist']) || !empty($backgroundAttribution['credit'])): ?> · Автор: <?=e($backgroundAttribution['artist']??$backgroundAttribution['credit'])?><?php endif; ?><?php if(!empty($backgroundAttribution['license'])): ?> · Ліцензія: <?php if($backgroundLicenseUrl): ?><a href="<?=e($backgroundLicenseUrl)?>" target="_blank" rel="noopener noreferrer"><?=e($backgroundAttribution['license'])?></a><?php else: ?><?=e($backgroundAttribution['license'])?><?php endif; ?><?php endif; ?></p>
        <?php endif; ?>
        <label>Масштаб<select id="qs-background-size"><option value="cover" <?=($preferences['background_size']??'cover')==='cover'?'selected':''?>>Заповнити область</option><option value="contain" <?=($preferences['background_size']??'')==='contain'?'selected':''?>>Розмістити повністю</option><option value="repeat" <?=($preferences['background_size']??'')==='repeat'?'selected':''?>>Повторювати зображення</option></select></label>
        <label>Позиція<select id="qs-background-position"><?php foreach(['center center'=>'По центру','center top'=>'Зверху','center bottom'=>'Знизу','left center'=>'Ліворуч','right center'=>'Праворуч'] as $v=>$label): ?><option value="<?=e($v)?>" <?=($preferences['background_position']??'center center')===$v?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select></label>
        <label>Затемнення <span id="qs-overlay-value"><?=round((float)($preferences['background_overlay']??.32)*100)?>%</span><input id="qs-background-overlay" type="range" min="0" max="85" step="5" value="<?=round((float)($preferences['background_overlay']??.32)*100)?>"></label>
        <div class="actions"><button type="button" class="btn primary small" id="qs-background-save">Зберегти фон</button><button type="button" class="btn ghost small" id="qs-background-remove" <?=empty($preferences['background_path'])?'disabled':''?>>Повернути стандартний</button></div>
      </div>
      <p class="qs-settings-status muted" id="qs-settings-status" role="status">Зміни теми, кольору та мови зберігаються автоматично.</p>
    </section>
  </div>
  <?php endif; ?>
  <div id="google_translate_element" hidden></div>
  <?php if($me): ?>
    <?php
      $roleLabels = ['teacher'=>'Викладач', 'student'=>'Учень', 'admin'=>'Адміністратор'];
      $roleLabel = $roleLabels[$me['role'] ?? ''] ?? (string)($me['role'] ?? '');
      $profileInitial = mb_strtoupper(mb_substr(trim((string)($me['name'] ?? 'U')), 0, 1, 'UTF-8'), 'UTF-8');
      $premiumHref = ($me['role'] ?? '') === 'admin' ? url('admin/premium') : url('subscribe');
    ?>
    <div class="qs-profile-wrap user-menu" id="qs-profile-wrap">
      <button type="button" class="qs-profile-trigger" id="qs-profile-trigger" aria-expanded="false" aria-haspopup="true" aria-controls="qs-profile-menu" aria-label="Відкрити меню облікового запису">
        <span class="qs-profile-avatar" aria-hidden="true"><?=e($profileInitial)?></span>
        <span class="qs-profile-info">
          <span class="qs-profile-name">Обліковий запис</span>
          <span class="qs-profile-role"><?=e($me['name'])?></span>
        </span>
        <span class="qs-profile-caret" aria-hidden="true">⌄</span>
      </button>
      <div class="qs-profile-menu" id="qs-profile-menu" role="menu" hidden aria-label="Меню профілю">
        <div class="qs-profile-menu__head">
          <span class="qs-profile-menu__avatar" aria-hidden="true"><?=e($profileInitial)?></span>
          <span class="qs-profile-menu__identity">
            <strong>Обліковий запис</strong>
            <span><?=e($me['name'])?><?=!empty($me['email']) ? ' · '.e($me['email']) : ''?></span>
            <small><?=e($roleLabel)?></small>
          </span>
        </div>
        <button type="button" class="qs-profile-menu__item" id="qs-menu-open-settings" role="menuitem" aria-expanded="false">
          <span class="qs-profile-menu__icon" aria-hidden="true">⚙️</span>
          <span>Налаштування</span>
        </button>
        <a class="qs-profile-menu__item" href="<?=e(url('code-lab'))?>" role="menuitem">
          <span class="qs-profile-menu__icon" aria-hidden="true">⌨️</span>
          <span>Code Lab</span>
        </a>
        <div class="qs-profile-menu__divider" role="separator"></div>
        <a class="qs-profile-menu__item" href="<?=e(url('change-password'))?>" role="menuitem">
          <span class="qs-profile-menu__icon" aria-hidden="true">🔑</span>
          <span>Змінити пароль</span>
        </a>
        <a class="qs-profile-menu__item" href="<?=e($premiumHref)?>" role="menuitem">
          <span class="qs-profile-menu__icon" aria-hidden="true">⭐</span>
          <span>Premium-підписка</span>
        </a>
        <a class="qs-profile-menu__item is-danger" href="<?=e(url('logout'))?>" role="menuitem">
          <span class="qs-profile-menu__icon" aria-hidden="true">↪</span>
          <span>Вийти з облікового запису</span>
        </a>
      </div>
    </div>
  <?php elseif($isPublicHome): ?>
    <div class="qs-landing-nav"><a class="qs-landing-login" href="<?=e(url('login'))?>">Увійти</a><a class="qs-landing-button qs-landing-primary" href="<?=e(url('register'))?>">Реєстрація <span aria-hidden="true">↗</span></a></div>
  <?php endif; ?>
</header><style>
/* Compact top navigation: visible destinations + account dropdown. */
.top.qs-app-header {
  display:flex; flex-wrap:nowrap; align-items:center; justify-content:flex-start;
  gap:clamp(8px,1.8vw,24px); width:100%; max-width:100vw; min-width:0;
  box-sizing:border-box; overflow:visible;
}
.top.qs-app-header > .brand { flex:0 0 auto; min-width:0; white-space:nowrap; }
.qs-main-nav { display:flex; align-items:center; flex:0 1 auto; min-width:0; gap:clamp(4px,1vw,12px); margin-left:clamp(4px,1.2vw,18px); }
.qs-main-nav__link {
  display:inline-flex; align-items:center; justify-content:center; min-height:42px;
  padding:8px 13px; border:1px solid transparent; border-radius:9px;
  color:var(--muted); font-size:14px; font-weight:800; white-space:nowrap;
  transition:color .18s ease,background .18s ease,border-color .18s ease;
}
.qs-main-nav__link:hover,.qs-main-nav__link:focus-visible {
  color:var(--accent); background:var(--accent-soft); border-color:color-mix(in srgb,var(--accent) 22%,var(--line)); outline:none;
}
.qs-settings-wrap { display:contents; }
.qs-profile-wrap { position:relative; display:flex; align-items:center; flex:0 0 auto; min-width:0; margin-left:auto; z-index:1800; }
.top .qs-profile-trigger {
  display:inline-flex; align-items:center; gap:10px; min-height:46px; max-width:min(280px,42vw);
  padding:4px 11px 4px 5px; border:1px solid var(--line); border-radius:11px;
  background:var(--surface); color:var(--ink); font:inherit; text-align:left; cursor:pointer;
  box-shadow:var(--shadow-sm); transition:border-color .18s ease,background .18s ease,box-shadow .18s ease;
}
.top .qs-profile-trigger:hover,.top .qs-profile-trigger[aria-expanded="true"] {
  border-color:color-mix(in srgb,var(--accent) 55%,var(--line)); background:var(--accent-soft); box-shadow:var(--shadow-md);
}
.top .qs-profile-trigger:focus-visible { outline:2px solid var(--accent); outline-offset:3px; }
.qs-profile-avatar { display:grid; place-items:center; flex:0 0 36px; width:36px; height:36px; border-radius:9px; background:linear-gradient(145deg,var(--accent),color-mix(in srgb,var(--accent) 58%,#9a8cf5)); color:#fff; font-size:16px; font-weight:900; }
.qs-profile-info { display:flex; flex-direction:column; align-items:flex-start; gap:3px; min-width:0; }
.qs-profile-name { display:block; max-width:190px; overflow:hidden; color:var(--ink); font-size:13px; font-weight:850; line-height:1.2; text-overflow:ellipsis; white-space:nowrap; }
.qs-profile-role { display:block; max-width:190px; overflow:hidden; color:var(--muted); font-size:10px; font-weight:700; line-height:1.2; text-overflow:ellipsis; white-space:nowrap; }
.qs-profile-caret { display:inline-flex; align-items:center; justify-content:center; flex:0 0 18px; width:18px; height:18px; color:var(--muted); font-size:20px; line-height:1; transition:transform .18s ease; }
.qs-profile-trigger[aria-expanded="true"] .qs-profile-caret { transform:rotate(180deg); }
.qs-profile-menu {
  position:absolute; top:calc(100% + 9px); right:0; width:min(320px,calc(100vw - 20px));
  display:flex; flex-direction:column; gap:4px; box-sizing:border-box; padding:8px;
  border:1px solid var(--line); border-radius:13px; background:var(--surface); color:var(--ink);
  box-shadow:0 18px 48px rgba(0,0,0,.22); z-index:2147483000; overscroll-behavior:contain;
}
.qs-profile-menu[hidden] { display:none !important; }
.qs-profile-menu__head { display:flex; align-items:center; gap:11px; padding:10px 9px 13px; margin-bottom:4px; border-bottom:1px solid var(--line); }
.qs-profile-menu__avatar { display:grid; place-items:center; width:42px; height:42px; flex:0 0 42px; border-radius:11px; background:var(--accent-soft); color:var(--accent); font-size:18px; font-weight:900; }
.qs-profile-menu__identity { display:grid; gap:3px; min-width:0; }
.qs-profile-menu__identity strong { overflow:hidden; font-size:13px; text-overflow:ellipsis; white-space:nowrap; }
.qs-profile-menu__identity span { overflow:hidden; color:var(--muted); font-size:11px; text-overflow:ellipsis; white-space:nowrap; }
.qs-profile-menu__identity small { color:var(--accent); font-size:10px; font-weight:800; }
.qs-profile-menu__item {
  display:flex; align-items:center; gap:10px; width:100%; min-height:43px; box-sizing:border-box;
  padding:9px 11px; border:0; border-radius:9px; background:transparent; color:var(--ink);
  font:inherit; font-size:13px; text-align:left; text-decoration:none; cursor:pointer;
}
.qs-profile-menu__item:hover,.qs-profile-menu__item:focus-visible { background:var(--surface-soft); outline:none; }
.qs-profile-menu__icon { display:grid; place-items:center; width:25px; flex:0 0 25px; font-size:16px; }
.qs-profile-menu__divider { height:1px; margin:5px 4px; background:var(--line); }
.qs-profile-menu__item.is-danger { color:var(--danger,#d45b67); }
@media(max-width:640px) {
  .top.qs-app-header { gap:7px; padding:8px max(9px,env(safe-area-inset-left)) 8px max(9px,env(safe-area-inset-right)); }
  .top.qs-app-header > .brand { gap:7px; font-size:clamp(14px,4vw,17px); }
  .top.qs-app-header > .brand .logo { width:34px; height:34px; flex-basis:34px; }
  .qs-main-nav { gap:2px; margin-left:0; }
  .qs-main-nav__link { min-height:38px; padding:6px 8px; border-radius:7px; font-size:12px; }
  .qs-profile-wrap { max-width:43vw; }
  .top .qs-profile-trigger { min-height:40px; gap:6px; padding:3px 6px 3px 4px; border-radius:9px; }
  .qs-profile-avatar { width:31px; height:31px; flex-basis:31px; border-radius:8px; font-size:14px; }
  .qs-profile-name { max-width:clamp(76px,23vw,120px); font-size:11px; }
  .qs-profile-role,.qs-profile-caret { display:none; }
  .qs-profile-menu { position:fixed; top:62px; right:8px; max-height:calc(100dvh - 76px); overflow-y:auto; }
}
@media(max-width:390px) {
  .top.qs-app-header { gap:5px; }
  .top.qs-app-header > .brand { font-size:14px; }
  .top.qs-app-header > .brand > span:not(.logo) { display:none; }
  .qs-main-nav__link { padding-inline:6px; font-size:11px; }
  .qs-profile-name { max-width:82px; font-size:10px; }
}
</style>
<script>
(function () {
  'use strict';
  var wrap = document.getElementById('qs-profile-wrap');
  var button = document.getElementById('qs-profile-trigger');
  var menu = document.getElementById('qs-profile-menu');
  if (!wrap || !button || !menu || wrap.dataset.initialized === '1') return;
  wrap.dataset.initialized = '1';

  function setOpen(open, restoreFocus) {
    menu.hidden = !open;
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    button.setAttribute('aria-label', open ? 'Закрити меню облікового запису' : 'Відкрити меню облікового запису');
    if (open) {
      var first = menu.querySelector('a[href], button:not([disabled])');
      if (first) { try { first.focus({preventScroll:true}); } catch (_) { first.focus(); } }
    } else if (restoreFocus) {
      try { button.focus({preventScroll:true}); } catch (_) { button.focus(); }
    }
  }

  button.addEventListener('click', function (event) {
    event.preventDefault();
    event.stopPropagation();
    setOpen(menu.hidden, false);
  });

  menu.addEventListener('click', function (event) {
    var settings = event.target.closest('#qs-menu-open-settings');
    if (settings) {
      event.preventDefault();
      setOpen(false, false);
      if (typeof window.qsToggleSettings === 'function') window.qsToggleSettings(null, event);
      return;
    }
    if (event.target.closest('a[href]')) setOpen(false, false);
  });

  document.addEventListener('click', function (event) {
    if (!wrap.contains(event.target)) setOpen(false, false);
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !menu.hidden) setOpen(false, true);
  });
})();
</script>
<script>
window.qsToggleSettings = window.qsToggleSettings || function (button, event) {
    if (event) {
        event.preventDefault();
        event.stopPropagation();
    }

    var panel = document.getElementById('qs-settings-panel');
    if (!panel) return false;

    var open = panel.hidden;
    panel.hidden = !open;
    panel.setAttribute('aria-hidden', open ? 'false' : 'true');
    panel.style.removeProperty('display');

    var triggers = [document.getElementById('qs-menu-open-settings')].filter(Boolean);
    triggers.forEach(function (trigger) {
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    if (open) {
        var anchor = document.getElementById('qs-profile-trigger');
        if (anchor && anchor.getBoundingClientRect) {
            var rect = anchor.getBoundingClientRect();
            var mobile = window.matchMedia && window.matchMedia('(max-width: 760px)').matches;
            panel.style.setProperty('position', 'fixed', 'important');
            panel.style.setProperty('top', Math.max(mobile ? 70 : 72, rect.bottom + 8) + 'px', 'important');
            panel.style.setProperty('left', mobile ? '6px' : 'auto', 'important');
            panel.style.setProperty('right', mobile ? '6px' : Math.max(12, window.innerWidth - rect.right) + 'px', 'important');
        }
        var focus = panel.querySelector('select, input, button');
        if (focus) setTimeout(function () {
            try { focus.focus({ preventScroll: true }); }
            catch (error) { focus.focus(); }
        }, 30);
    } else if (button && !button.hasAttribute('hidden')) {
        button.focus();
    }

    return false;
};
window.qsSpeak=window.qsSpeak||function(text,lang){text=String(text||'').trim();if(!text||!('speechSynthesis'in window)||!window.SpeechSynthesisUtterance)return false;try{window.speechSynthesis.cancel();var u=new SpeechSynthesisUtterance(text);u.lang=lang||document.documentElement.lang||'en-US';u.rate=1;var voices=window.speechSynthesis.getVoices();var prefix=u.lang.toLowerCase().split('-')[0];var v=voices.find(function(x){return x.lang&&x.lang.toLowerCase()===u.lang.toLowerCase()})||voices.find(function(x){return x.lang&&x.lang.toLowerCase().startsWith(prefix)});if(v)u.voice=v;u.onerror=function(){};window.speechSynthesis.speak(u);if(!voices.length)window.speechSynthesis.onvoiceschanged=function(){try{if(window.speechSynthesis.speaking)return;}catch(e){}};return true;}catch(e){return false;}};</script>
<script defer src="<?=e(base_url().'/public/js/layout-header-15.js?v=20261211-01')?>"></script><script defer src="<?=e(base_url().'/public/js/color-settings.js?v=20261205-06')?>"></script>


<main class="container">
<?php if($m=flash()): ?><div class="flash"><?=e($m)?></div><?php endif; ?>