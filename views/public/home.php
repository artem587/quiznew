<?php
$features = [
    ['Тести та вправи', 'Створюйте завдання з вибором відповіді, пропусками, зіставленням і складанням речень.', 'lavender', 'M5 4h14v16H5z M8 9l1 1 2-2 M13 9h3 M8 15l1 1 2-2 M13 15h3'],
    ['Картки та англійська', 'Практикуйте лексику з навчальними картками, аудіо й повторенням у власному темпі.', 'green', 'M7 5h13v13H7z M4 8v13h13 M10 14l2-5 2 5 M11 12h2 M16 10h2m-2 3h2'],
    ['Курси та прогрес', 'Організовуйте матеріали курсу, призначайте вправи й переглядайте результати учнів.', 'peach', 'M4 19h16M7 16v-5m5 5V8m5 8V5'],
];
?>
<div class="qs-landing">
  <section class="qs-landing-hero" aria-labelledby="qs-landing-title">
    <div class="qs-landing-intro">
      <span class="qs-kicker"><span></span> ПЛАТФОРМА ДЛЯ ІНТЕРАКТИВНОГО НАВЧАННЯ</span>
      <h1 id="qs-landing-title">Навчайся.<br>Створюй.<br><em>Перевіряй.</em></h1>
      <p>Перетворюйте уроки на тести, ігри та інтерактивні вправи. Для вчителів, учнів і всіх, хто любить вчитися.</p>
      <div class="qs-landing-actions">
        <a class="qs-landing-button qs-landing-primary" href="<?=e(url('register'))?>">Почати безкоштовно <span aria-hidden="true">↗</span></a>
        <a class="qs-landing-button qs-landing-secondary" href="#mozhlyvosti">Що всередині <span aria-hidden="true">↓</span></a>
      </div>
    </div>
    <div class="qs-landing-art" aria-hidden="true">
      <div class="qs-orbit qs-orbit-one"></div><div class="qs-orbit qs-orbit-two"></div>
      <div class="qs-art-label"><span></span> QUIZSPACE LIVE</div>
      <div class="qs-sample">
        <div class="qs-sample-top"><strong>Q<span>·</span> Live</strong><span>Питання 03 / 10</span></div>
        <div class="qs-sample-body">
          <span>АНГЛІЙСЬКА · ЛЕКСИКА</span>
          <strong>Що означає «curious»?</strong>
          <div class="qs-sample-answers"><span>А&nbsp; Спокійний</span><span>✓&nbsp; Допитливий</span><span>В&nbsp; Сміливий</span><span>Г&nbsp; Уважний</span></div>
        </div>
      </div>
      <div class="qs-art-note"><b>✦</b><span>Інтерактивний квіз</span></div>
    </div>
  </section>

  <section id="mozhlyvosti" class="qs-landing-features" aria-labelledby="qs-features-title">
    <span class="qs-kicker">МОЖЛИВОСТІ</span>
    <h2 id="qs-features-title">Від вправи до цілого курсу</h2>
    <div class="qs-feature-grid">
      <?php foreach ($features as [$title, $description, $tone, $icon]): ?>
        <article class="qs-feature">
          <span class="qs-feature-icon qs-tone-<?=e($tone)?>" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="<?=e($icon)?>"/></svg></span>
          <h3><?=e($title)?></h3>
          <p><?=e($description)?></p>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="qs-live-band">
    <div><span class="qs-kicker">QUIZSPACE LIVE</span><h2>Нехай увесь клас грає разом</h2><p>Запускайте ігрові сесії, запрошуйте учнів за PIN-кодом або QR-кодом і стежте за результатами наживо.</p></div>
    <a class="qs-landing-button qs-landing-primary" href="<?=e(url('register'))?>">Створити обліковий запис <span aria-hidden="true">↗</span></a>
  </section>
</div>
