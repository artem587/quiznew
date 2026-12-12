<div class="arcade-library-page">
  <div class="arcade-library-hero">
    <div class="arcade-hero-copy">
      <a class="back" href="<?=url('course/'.$courseId)?>">← До курсу</a>
      <span class="eyebrow">QUIZSPACE PLAYGROUND</span>
      <h1>Виберіть свою гру</h1>
      <p>Змагання для одного учасника або цілого класу. Учитель створює кімнату, а гравці підключаються за PIN-кодом чи QR-кодом.</p>
      <div class="arcade-hero-chips">
        <span>✦ 7 ігрових світів</span>
        <span>♟ 1+ гравців</span>
        <span>⌁ Телефон і комп’ютер</span>
      </div>
    </div>
    <div class="arcade-hero-art" aria-hidden="true">
      <span class="arcade-hero-orbit orbit-one"></span>
      <span class="arcade-hero-orbit orbit-two"></span>
      <div class="arcade-hero-showcase">
        <img class="arcade-hero-showcase-img" src="<?=e(base_url().'/public/images/arcade/hero-arcade.jpg')?>" alt="" loading="eager">
      </div>
      <span class="arcade-hero-sticker sticker-one">⭐</span>
      <span class="arcade-hero-sticker sticker-two">🏆</span>
      <span class="arcade-hero-sticker sticker-three">✨</span>
    </div>
  </div>

  <?php if(in_array(($me['role']??''),['teacher','admin'],true)): ?>
  <form method="post" action="<?=url('arcade-start/'.$courseId)?>" class="arcade-library-form">
    <input type="hidden" name="csrf" value="<?=csrf()?>">
    <div class="arcade-section-heading">
      <div>
        <span class="eyebrow">КРОК 01</span>
        <h2>Оберіть ігровий світ</h2>
        <p class="muted">Кожна гра має власну 3D-сцену, механіку й анімацію прогресу.</p>
      </div>
      <span class="arcade-count-pill"><?=count($templates)?> ІГОР</span>
    </div>
    <section class="arcade-template-grid" aria-label="Шаблони ігор">
      <?php $first=true; foreach($templates as $key=>$template): ?>
        <label class="arcade-template-card arcade-template-card--<?=e($key)?>">
          <input type="radio" name="template" value="<?=e($key)?>" <?=$first?'checked':''?> required>
          <?php $coverRel='/public/images/arcade/'.rawurlencode((string)$key).'.jpg'; $hasCover=is_file(__DIR__.'/../../public/images/arcade/'.basename((string)$key).'.jpg'); ?>
          <span class="arcade-card-cover<?=$hasCover?'':' is-missing'?>">
            <?php if($hasCover): ?><img class="arcade-card-cover-img" src="<?=e(base_url().$coverRel)?>" alt="<?=e($template['title'])?>" loading="eager" decoding="async" onerror="this.closest('.arcade-card-cover')?.classList.add('is-missing')"><?php endif; ?>
            <span class="arcade-card-fallback" aria-hidden="true"><span class="arcade-card-fallback-emoji"><?=e($template['emoji'])?></span><span class="arcade-card-fallback-title"><?=e($template['title'])?></span></span>
            <span class="arcade-card-badge" aria-hidden="true"><?=e($template['emoji'])?></span>
            <span class="arcade-card-number">0<?=array_search($key,array_keys($templates),true)+1?></span>
            <span class="arcade-card-select" aria-hidden="true">✓</span>
          </span>
          <span class="arcade-template-content">
            <span class="arcade-template-title"><?=e($template['title'])?></span>
            <span class="arcade-template-description"><?=e($template['description'])?></span>
            <span class="arcade-template-mechanic"><span>ІГРОВА МЕХАНІКА</span><?=e($template['mechanic'])?></span>
          </span>
        </label>
      <?php $first=false; endforeach; ?>
    </section>
    <section class="arcade-source-card">
      <div class="arcade-source-copy">
        <span class="eyebrow">КРОК 02</span>
        <h2>На основі якого квізу створити гру?</h2>
        <p class="muted">Використаємо наявний квіз курсу «<?=e($course['title'])?>». Запитання буде перемішано автоматично, усі учасники отримають однакові завдання.</p>
      </div>
      <?php if($sourceQuizzes): ?>
        <label class="arcade-source-select">Оберіть квіз<select name="source" required><?php $groupLabel=null; foreach($sourceQuizzes as $source): ?><?php if($groupLabel!==$source['label']): if($groupLabel!==null): ?></optgroup><?php endif; $groupLabel=$source['label']; ?><optgroup label="<?=e($groupLabel)?>"><?php endif; ?><option value="<?=e($source['quiz_type'].':'.(int)$source['id'])?>"><?=e($source['title'])?> · <?=(int)$source['question_count']?> запитань</option><?php endforeach; ?><?php if($groupLabel!==null): ?></optgroup><?php endif; ?></select></label>
        <button class="btn primary wide arcade-launch-button" type="submit"><span>Створити ігрову кімнату</span><b>→</b></button>
      <?php else: ?>
        <div class="arcade-empty-source"><strong>Поки немає відповідного квізу</strong><span>Створіть квіз із запитаннями та правильними відповідями, а потім поверніться сюди.</span><?php if(($me['role']??'')!=='student'): ?><a class="btn primary" href="<?=url('task-create/'.$courseId)?>">＋ Створити квіз</a><?php endif; ?></div>
      <?php endif; ?>
    </section>
  </form>
  <?php else: ?>
    <section class="arcade-source-card arcade-student-arcade-note"><strong>Ігрову кімнату запускає вчитель</strong><p class="muted">Отримайте від учителя PIN-код або QR-посилання та приєднайтеся до матчу. У кімнаті може грати один або багато учасників.</p></section>
  <?php endif; ?>

  <section class="arcade-join-panel">
    <div class="arcade-join-icon">🎟️</div>
    <div class="arcade-join-copy">
      <span class="eyebrow">УЖЕ МАЄТЕ ЗАПРОШЕННЯ?</span>
      <h2>Увійти до кімнати</h2>
      <p class="muted">Введіть шестизначний код кімнати, який надіслав учитель.</p>
    </div>
    <form method="post" action="<?=url('arcade-join/'.$courseId)?>" class="arcade-join-form">
      <input type="hidden" name="csrf" value="<?=csrf()?>">
      <input id="arcadeMatchCode" name="match_code" type="text" inputmode="text" autocomplete="off" maxlength="6" minlength="6" pattern="[A-Za-z0-9]{6}" placeholder="КОД ГРИ" required>
      <button class="btn primary" type="submit">Приєднатися →</button>
    </form>
  </section>
</div>
