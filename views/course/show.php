<div class="page-head"><div><a class="back" href="<?= $me['role']==='admin' ? url('admin/teachers') : url('teacher/courses') ?>">← Назад</a><span class="eyebrow">КУРС</span><h1><?=e($course['title'])?></h1><p class="muted"><?=e($course['description'])?></p><div class="meta"><span>👨‍🏫 <?=e($course['teacher_name'])?></span></div></div><?php if($me['role']==='teacher'||$me['role']==='admin'): ?><div class="actions"><a class="btn ghost" href="<?=url('course-edit/'.$course['id'])?>">✎ Редагувати</a><form method="post" action="<?=url('delete/'.$course['id'].'/course')?>" data-confirm="Видалити курс і всі матеріали?"><input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn danger">🗑</button></form></div><?php endif; ?></div>
<?php if($me['role']==='teacher'||$me['role']==='admin'): ?><div class="quick"><a class="btn primary" href="<?=url('task-create/'.$course['id'])?>">＋ Завдання</a><a class="btn ghost" href="<?=url('students/'.$course['id'])?>">Учні</a><a class="btn ghost" href="<?=url('analytics/'.$course['id'])?>">📊 Аналітика</a></div><?php endif; ?>
<div class="course-quiz-search" role="search"><label for="course-quiz-search-input">Пошук квізів і вправ</label><input type="search" id="course-quiz-search-input" placeholder="Введіть назву або тип квізу…" autocomplete="off"><p class="muted" id="course-quiz-search-status" aria-live="polite">Пошук охоплює всі матеріали цього курсу.</p></div><div class="card empty course-quiz-search-empty" id="course-quiz-search-empty" hidden>За вашим запитом нічого не знайдено.</div>
<section class="content-section arcade-course-shortcut"><div class="section-title"><div><span class="eyebrow">QUIZSPACE ARCADE</span><h2>🏆 Інтерактивні мініігри</h2><p class="muted">Створіть змагання для двох учнів: гонка, перетягування каната, ракети, башти або пошук скарбів.</p></div><a class="btn primary" href="<?=url('arcade-library/'.$course['id'])?>">Обрати ігровий шаблон →</a></div></section>

<section class="content-section"><div class="section-title"><div><span class="eyebrow">ТЕСТУВАННЯ</span><h2>Тести</h2></div></div><div class="quiz-list-stack"><?php foreach($quizzes as $q): ?><div class="card material-card quiz-list-card">
<div class="quiz-card-icon icon">📝</div>
<div class="quiz-card-content"><div class="quiz-type-badge"><?=($q['quiz_type']==='true_false'?'ПРАВДА ЧИ ХИБА':'ЗВИЧАЙНИЙ ТЕСТ')?></div>
<div class="quiz-card-main">
<h3 class="quiz-card-title"><?=e($q['title'])?></h3>
<?php if(!empty($q['description'])): ?><p class="muted quiz-card-description"><?=e($q['description'])?></p><?php endif; ?>
<div class="meta quiz-card-meta"><span>📝 <?=$q['question_count']?> питань</span></div>
</div></div>
<div class="actions quiz-card-actions">
<a class="btn primary quiz-card-play" href="<?=url('quiz-play/'.$q['id'])?>">▶ Пройти</a>
<?php if($me['role']!=='student'): ?><form method="post" action="<?=url('live-from-quiz/'.$q['id'])?>"><input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn ghost small" title="Створити змагання на основі цього квізу">⚡ Live</button></form><?php endif; ?>
<?php if($me['role']!=='student'): ?>
<a class="btn ghost quiz-card-icon-btn" href="<?=url('quiz-edit/'.$q['id'])?>" title="Редагувати" aria-label="Редагувати">✎</a>
<form method="post" action="<?=url('delete/'.$q['id'].'/quiz')?>" data-confirm="Видалити тест?"><input type="hidden" name="csrf" value="<?=csrf()?>"><button type="submit" class="btn danger quiz-card-icon-btn" title="Видалити" aria-label="Видалити">🗑</button></form>
<?php endif; ?>
</div>
</div><?php endforeach; ?><?php if(!$quizzes): ?><div class="card empty">Тестів ще немає.</div><?php endif; ?></div></section>

<?php
$specialQuizGroups = [
  'fill' => ['title'=>'Вставити пропущене слово', 'icon'=>'✍️', 'count'=>'fill_count', 'play'=>'game-quiz/', 'edit'=>'fill-quiz-edit/'],
  'sentence' => ['title'=>'Скласти речення', 'icon'=>'🔀', 'count'=>'sentence_count', 'play'=>'game-quiz/', 'edit'=>'sentence-quiz-edit/'],
  'letters' => ['title'=>'Скласти слово', 'icon'=>'🔤', 'count'=>'letter_count', 'play'=>'letters-quiz-play/', 'edit'=>'letters-quiz-edit/'],
  'true_false' => ['title'=>'Правда чи хиба', 'icon'=>'☑️', 'count'=>'question_count', 'play'=>'quiz-play/', 'edit'=>'quiz-edit/'],
  'flashcards' => ['title'=>'Навчальні картки', 'icon'=>'🃏', 'count'=>'card_count', 'play'=>'flashcard-quiz-play/', 'edit'=>'flashcard-quiz-edit/'],
];
foreach ($specialQuizGroups as $specialType => $cfg):
  $groupItems = array_values(array_filter(($gameQuizzes ?? []), static fn($q) => ($q['quiz_type'] ?? '') === $specialType));
?>
<section class="content-section quiz-type-section quiz-type-section--<?=e($specialType)?>">
  <div class="section-title"><div><span class="eyebrow">ОКРЕМИЙ РЕЖИМ</span><h2><?=e($cfg['title'])?></h2><p class="muted"><?php if($specialType==='flashcards'): ?>Навчальні двосторонні картки: натисніть картку, щоб перевернути її та побачити відповідь. Це режим повторення, а не тест із правильними та неправильними відповідями.<?php else: ?>Збережені матеріали цього типу.<?php endif; ?></p></div><?php if($specialType==='flashcards' && $me['role']!=='student'): ?><a class="btn primary" href="<?=url('flashcard-quiz-create/'.$course['id'])?>">＋ Створити квіз із картками</a><?php endif; ?></div>
  <div class="quiz-list-stack">
    <?php foreach ($groupItems as $item): $count=(int)($item[$cfg['count']] ?? 0); ?>
      <div class="card material-card quiz-list-card quiz-type-card">
        <div class="quiz-card-icon icon"><?=e($cfg['icon'])?></div>
        <div class="quiz-card-content"><div class="quiz-type-badge"><?=e(mb_strtoupper($cfg['title'],'UTF-8'))?></div>
          <div class="quiz-card-main"><h3 class="quiz-card-title"><?=e($item['title'])?></h3><div class="meta quiz-card-meta"><span><?= $count ?> <?= $specialType==='fill' ? 'завдань' : ($specialType==='sentence' ? 'речень' : ($specialType==='letters' ? 'слів і словосполучень' : ($specialType==='flashcards' ? 'карток' : 'тверджень'))) ?></span></div></div>
        </div>
        <div class="actions quiz-card-actions quiz-type-actions">
          <a class="btn primary" href="<?=url($cfg['play'].$item['id'])?>"><?= $specialType==='flashcards' ? (($me['role']==='student') ? '▶ Вивчати' : '👁 Попередній перегляд') : '▶ Відкрити' ?></a>
          <?php if($me['role']!=='student'): ?>
          <form method="post" action="<?=url('live-from-quiz/'.$item['id'])?>"><input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn ghost small" title="Створити Live-змагання з цього формату">⚡ Live</button></form>
          <a class="btn ghost quiz-card-icon-btn" href="<?=url(($cfg['edit']??'quiz-edit/').$item['id'])?>" title="Редагувати" aria-label="Редагувати">✎</a>
          <form method="post" action="<?=url('delete/'.$item['id'].'/gamequiz')?>" data-confirm="Видалити квіз «<?=e($item['title'])?>»?"><input type="hidden" name="csrf" value="<?=csrf()?>"><button type="submit" class="btn danger quiz-card-icon-btn" title="Видалити" aria-label="Видалити">🗑</button></form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$groupItems): ?><div class="card empty">Збережених квізів «<?=e($cfg['title'])?>» поки немає.</div><?php endif; ?>
  </div>
</section>
<?php endforeach; ?>

<?php $questionAnswerQuizzes=array_values(array_filter(($gameQuizzes??[]),static fn($q)=>($q['quiz_type']??'')==='qa')); ?>
<section class="content-section">
<div class="section-title"><div><span class="eyebrow">ЗАПИТАННЯ → ВІДПОВІДЬ</span><h2>Квізи «Запитання — відповідь»</h2><p class="muted">У конструкторі потрібно вказати запитання та правильну відповідь.</p></div><?php if($me['role']!=='student'): ?><a class="btn primary" href="<?=url('qa-quiz-create/'.$course['id'])?>">＋ Створити квіз</a><?php endif; ?></div>
<div class="quiz-list-stack">
<?php foreach($questionAnswerQuizzes as $qa): ?>
<div class="card material-card quiz-list-card"><div class="quiz-card-icon icon">❓</div><div class="quiz-card-content"><div class="quiz-card-main"><span class="quiz-type-badge">ЗАПИТАННЯ → ВІДПОВІДЬ</span><h3 class="quiz-card-title"><?=e($qa['title'])?></h3><p class="muted quiz-card-meta"><?=$qa['qa_count']?> запитань</p></div></div><div class="actions quiz-card-actions"><a class="btn primary" href="<?=url('qa-quiz-play/'.$qa['id'])?>">▶ Пройти</a><?php if($me['role']!=='student'): ?><form method="post" action="<?=url('live-from-quiz/'.$qa['id'])?>"><input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn ghost small">⚡ Live</button></form><a class="btn ghost" href="<?=url('qa-quiz-edit/'.$qa['id'])?>" title="Редагувати">✎</a><form method="post" action="<?=url('delete/'.$qa['id'].'/gamequiz')?>" data-confirm="Видалити квіз «Запитання — відповідь»?"><input type="hidden" name="csrf" value="<?=csrf()?>"><button type="submit" class="btn danger" title="Видалити">🗑</button></form><?php endif; ?></div></div>
<?php endforeach; ?>
<?php if(!$questionAnswerQuizzes): ?><div class="card empty">Квізів «Запитання — відповідь» поки немає.</div><?php endif; ?>
</div></section>

<section class="content-section">
<div class="section-title">
<div>
<span class="eyebrow">ЗАКРИТІ КАРТКИ</span>
<h2>Закриті картки</h2>
<p class="muted">Картки спочатку закриті. Учень відкриває їх, щоб побачити вміст.</p>
</div>
<?php if($me['role']!=='student'): ?>
<a class="btn primary" href="<?=url('memory-create/'.$course['id'])?>">＋ Створити набір закритих карток</a>
<?php endif; ?>
</div>
<div class="quiz-list-stack">
<?php foreach(($memorySets??[]) as $m): ?>
<div class="card material-card quiz-list-card">
<div class="quiz-card-icon icon">🃏</div>
<div class="quiz-card-content"><div class="quiz-card-main">
<span class="quiz-type-badge">ЗАКРИТІ КАРТКИ</span>
<h3 class="quiz-card-title"><?=e($m['title'])?></h3>
<p class="muted quiz-card-meta"><?=$m['card_count']?> карток</p>
</div></div>
<div class="actions quiz-card-actions">
<a class="btn primary" href="<?=url('memory-play/'.$m['id'])?>">▶ Відкрити</a>
<?php if($me['role']!=='student'): ?><form method="post" action="<?=url('live-from-memory/'.$m['id'])?>"><input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn ghost small">⚡ Live</button></form><?php endif; ?>
<?php if($me['role']!=='student'): ?>
<a class="btn ghost" href="<?=url('memory-edit/'.$m['id'])?>">✎</a>
<form method="post" action="<?=url('delete/'.$m['id'].'/memory')?>" data-confirm="Видалити набір?">
<input type="hidden" name="csrf" value="<?=csrf()?>">
<button class="btn danger">🗑</button>
</form>
<?php endif; ?>
</div>
</div>
<?php endforeach; ?>
</div>
<?php if(empty($memorySets)): ?>
<div class="card empty">Наборів закритих карток поки немає.</div>
<?php endif; ?>
</section>

<section class="content-section">
<div class="section-title"><div><span class="eyebrow">ОКРЕМИЙ ІГРОВИЙ РЕЖИМ</span><h2>Знайди однакові пари</h2><p class="muted">Учень відкриває дві картки. Якщо вони однакові, пара зникає з поля.</p></div><?php if($me['role']!=='student'): ?><a class="btn primary" href="<?=url('pairs-create/'.$course['id'])?>">＋ Створити гру</a><?php endif; ?></div>
<div class="quiz-list-stack">
<?php foreach(($pairSets??[]) as $pairSet): ?>
<div class="card material-card quiz-list-card"><div class="quiz-card-icon icon">🧠</div><div class="quiz-card-content"><div class="quiz-card-main"><span class="quiz-type-badge">ЗНАЙДИ ПАРИ</span><h3 class="quiz-card-title"><?=e($pairSet['title'])?></h3><p class="muted quiz-card-meta"><?=((int)$pairSet['card_count'])*2?> карток · <?=$pairSet['card_count']?> пар</p></div></div><div class="actions quiz-card-actions"><a class="btn primary" href="<?=url('pairs-play/'.$pairSet['id'])?>">▶ Грати</a><?php if($me['role']!=='student'): ?><form method="post" action="<?=url('live-from-memory/'.$pairSet['id'])?>"><input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn ghost small">⚡ Live</button></form><a class="btn ghost" href="<?=url('pairs-edit/'.$pairSet['id'])?>" title="Редагувати">✎</a><form method="post" action="<?=url('delete/'.$pairSet['id'].'/memory')?>" data-confirm="Видалити набір пар?"><input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn danger" type="submit">🗑</button></form><?php endif; ?></div></div>
<?php endforeach; ?>
<?php if(empty($pairSets)): ?><div class="card empty">Ігор «Знайди однакові пари» поки немає.</div><?php endif; ?>
</div></section>

<section class="content-section" id="matching-materials">
<div class="section-title">
  <div><span class="eyebrow">ПРАКТИКА</span><h2>Зіставлення</h2><p class="muted">Збережені вправи, у яких учень поєднує відповідні елементи.</p></div>
  <?php if(($me['role']??'')!=='student'): ?><a class="btn primary" href="<?=url('matching/'.$course['id'])?>">＋ Створити вправу на зіставлення</a><?php endif; ?>
</div>
<div class="quiz-list-stack">
<?php foreach(($matching??[]) as $m): ?>
  <div class="card material-card quiz-list-card">
    <div class="quiz-card-icon icon">🔗</div>
    <div class="quiz-card-content"><div class="quiz-card-main"><span class="quiz-type-badge">СОПОСТАВЛЕННЯ</span><h3 class="quiz-card-title"><?=e($m['title'])?></h3><p class="muted quiz-card-meta"><?=((int)$m['pair_count'])?> пар<?php if(!empty($m['description'])): ?> · <?=e($m['description'])?><?php endif; ?></p></div></div>
    <div class="actions quiz-card-actions"><a class="btn primary" href="<?=url('matching-play/'.$m['id'])?>">▶ Відкрити</a><?php if(($me['role']??'')!=='student'): ?><form method="post" action="<?=url('live-from-matching/'.$m['id'])?>"><input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn ghost small">⚡ Live</button></form><a class="btn ghost" href="<?=url('matching-edit/'.$m['id'])?>" title="Редагувати">✎</a><form method="post" action="<?=url('delete/'.$m['id'].'/matching')?>" data-confirm="Видалити вправу «<?=e($m['title'])?>»?"><input type="hidden" name="csrf" value="<?=csrf()?>"><button type="submit" class="btn danger" title="Видалити">🗑</button></form><?php endif; ?></div>
  </div>
<?php endforeach; ?>
<?php if(empty($matching)): ?><div class="card empty"><p>У цьому курсі ще немає збережених вправ «Зіставлення».</p><?php if(($me['role']??'')!=='student'): ?><a class="btn primary" href="<?=url('matching/'.$course['id'])?>">＋ Створити першу вправу</a><?php endif; ?></div><?php endif; ?>
</div></section>

<section class="content-section">
<div class="section-title"><div><span class="eyebrow">ПРАКТИКА</span><h2>Рулетка</h2><p class="muted">Збережені набори випадкового вибору.</p></div><?php if(($me['role']??'')!=='student'): ?><a class="btn primary" href="<?=url('roulette/'.$course['id'])?>">＋ Створити рулетку</a><?php endif; ?></div>
<div class="quiz-list-stack">
<?php foreach(($roulettes??[]) as $r): ?><div class="card material-card quiz-list-card"><div class="quiz-card-icon icon">🎡</div><div class="quiz-card-content"><div class="quiz-card-main"><span class="quiz-type-badge">РУЛЕТКА</span><h3 class="quiz-card-title"><?=e($r['title'])?></h3><p class="muted quiz-card-meta"><?=$r['segment_count']?> секторів</p></div></div><div class="actions quiz-card-actions"><a class="btn primary" href="<?=url('roulette-play/'.$r['id'])?>">▶ Відкрити</a><?php if(($me['role']??'')!=='student'):?><a class="btn ghost" href="<?=url('roulette-edit/'.$r['id'])?>">✎</a><form method="post" action="<?=url('delete/'.$r['id'].'/roulette')?>" data-confirm="Видалити?"><input type="hidden" name="csrf" value="<?=csrf()?>"><button type="submit" class="btn danger">🗑</button></form><?php endif;?></div></div><?php endforeach;?>
<?php if(empty($roulettes)): ?><div class="card empty">Рулеток у цьому курсі поки немає.</div><?php endif; ?>
</div></section>

<section class="content-section">
<div class="section-title"><div><span class="eyebrow">LIVE QUIZ</span><h2>🎮 Ігри з QR-кодом</h2><p class="muted">Запускайте гру на екрані, а учні приєднуються зі своїх телефонів.</p></div><?php if($me['role']!=='student'): ?><a class="btn primary" href="<?=url('live-create/'.$course['id'])?>">＋ Створити Live-гру</a><?php endif; ?></div>
<div class="quiz-list-stack">
<?php foreach(($liveGames??[]) as $lg): ?>
<div class="card material-card quiz-list-card"><div class="quiz-card-icon icon">🎮</div><div class="quiz-card-content"><div class="quiz-card-main"><span class="quiz-type-badge">ЗБЕРЕЖЕНИЙ КВІЗ</span><h3 class="quiz-card-title"><?=e($lg['title'])?></h3><p class="muted quiz-card-meta">Збережено <?=e($lg['created_at'])?> · PIN і QR створюються лише під час запуску.</p></div></div><div class="actions quiz-card-actions"><?php if($me['role']!=='student'): ?><a class="btn primary" href="<?=url('live-quiz/'.$lg['id'])?>">▶ Відкрити / Запустити</a><form method="post" action="<?=url('live-delete/'.$lg['id'])?>" data-confirm="Видалити цей Live-квіз разом з усіма його QR-сесіями?"><input type="hidden" name="csrf" value="<?=csrf()?>"><button type="submit" class="btn danger" title="Видалити Live-гру">🗑 Видалити</button></form><?php endif; ?></div></div>
<?php endforeach; ?>
</div>
<?php if(empty($liveGames)): ?><div class="card empty">Збережених Live-квізів ще немає. Створіть перший квіз — PIN та QR будуть створені лише під час запуску.</div><?php endif; ?>
</section>

<section class="content-section assignment-section">
<div class="section-title"><div><span class="eyebrow">НАВЧАЛЬНИЙ КЛАС</span><h2>Завдання для учнів</h2></div><?php if($me['role']!=='student'):?><a class="btn primary" href="<?=url('assignment-create/'.$course['id'])?>">＋ Призначити</a><?php endif;?></div>
<div class="grid">
<?php foreach(($assignments??[]) as $a): ?><div class="card assignment-card"><div class="icon">🎯</div><div class="grow"><h3><?=e($a['content_title'])?></h3><p class="muted"><?=e($a['content_type']==='free' ? ((($a['free_assignment_kind']??'')==='programming'||($a['free_answer_mode']??'')==='code')?'Програмування · Code Lab':'Вільне завдання') : $a['content_type'])?> · <?=$a['student_count']?> учнів<?php if($a['due_at']):?> · до <?=e($a['due_at'])?><?php endif;?></p></div><?php if($me['role']==='student'): ?><?php $studentTarget=match((string)$a['content_type']){'free'=>'free-task/'.$a['id'],'quiz'=>match((string)($a['quiz_type']??'')){'qa'=>'qa-quiz-play/'.$a['content_id'],'flashcards'=>'flashcard-quiz-play/'.$a['content_id'],'fill','sentence'=>'game-quiz/'.$a['content_id'],'letters'=>'letters-quiz-play/'.$a['content_id'],default=>'quiz-play/'.$a['content_id']},'memory'=>'memory-play/'.$a['content_id'],'matching'=>'matching-play/'.$a['content_id'],'roulette'=>'roulette-play/'.$a['content_id'],'bank'=>'bank-play/'.$a['content_id'],default=>''}; ?><?php if($studentTarget!==''): ?><a class="btn primary" href="<?=url($studentTarget)?>">Відкрити завдання →</a><?php else: ?><span class="muted">Завдання недоступне у цьому режимі</span><?php endif;?><?php elseif($me['role']!=='student'):?><form method="post" action="<?=url('delete/'.$a['id'].'/assignment')?>" data-confirm="Видалити призначення?"><input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn danger">🗑</button></form><?php endif;?></div><?php endforeach;?>
</div>
<?php if(empty($assignments)):?><div class="card empty">Призначених завдань поки немає.</div><?php endif;?>
</section>

<script>
(function(){
  const input=document.getElementById('course-quiz-search-input');
  if(!input)return;
  const status=document.getElementById('course-quiz-search-status');
  const empty=document.getElementById('course-quiz-search-empty');
  const cards=[...document.querySelectorAll('.content-section .quiz-list-card')];
  const sections=[...document.querySelectorAll('.content-section')].filter(section=>section.querySelector('.quiz-list-stack'));
  const normalize=value=>String(value||'').toLocaleLowerCase('uk-UA').normalize('NFKC').replace(/\s+/g,' ').trim();
  function filter(){
    const query=normalize(input.value);let found=0;
    cards.forEach(card=>{const matches=!query||normalize(card.innerText).includes(query);card.hidden=!matches;if(matches)found++;});
    sections.forEach(section=>{
      const sectionCards=section.querySelectorAll('.quiz-list-card');
      const matchCount=[...sectionCards].filter(card=>!card.hidden).length;
      section.hidden=!!query&&matchCount===0;
      const placeholder=section.querySelector('.card.empty');
      if(placeholder&&query)placeholder.hidden=true;
      else if(placeholder&&!query)placeholder.hidden=false;
    });
    if(empty)empty.hidden=!query||found>0;
    if(status)status.textContent=query?`Знайдено матеріалів: ${found}`:'Пошук охоплює всі матеріали цього курсу.';
  }
  input.addEventListener('input',filter);
  input.addEventListener('keydown',event=>{if(event.key==='Escape'){input.value='';filter();}});
  filter();
})();
</script>
