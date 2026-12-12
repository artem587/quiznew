<?php
$score=(int)($attempt['score']??$score??0);
$total=(int)($attempt['total']??$total??0);
$percent=$total?round($score/$total*100):0;
$courseId=(int)($attempt['course_id']??0);
$title=$attempt['material_title']??'Результат';
$type=(string)($attempt['type']??'');
$isClosedCardsMode=$type==='memory';
$isLettersMode=$type==='letters';
$isPerBlockPointsMode=$isClosedCardsMode||$isLettersMode;
$isViewMode=$type==='flashcards';
$metricLabel=$isPerBlockPointsMode?'Набрано балів':($isViewMode?'Переглянуто':($type==='pairs'?'Знайдено пар':'Правильних відповідей'));
?>
<div class="page-head">
  <div>
    <span class="eyebrow">РЕЗУЛЬТАТ</span>
    <h1><?=e($title)?></h1>
    <p class="muted">Ваша попытка завершена и сохранена.</p>
  </div>
</div>

<section class="card result">
  <div class="big">🎯 <?=$score?> / <?=$total?></div>
  <h1><?=$percent?>%</h1>
  <p class="muted"><?=e($metricLabel)?>: <?=$score?> із <?=$total?></p>
</section>

<?php if(!empty($results)): ?>
<section class="stack" style="margin-top:18px">
<?php foreach($results as $i=>$r): ?>
  <article class="card result-answer">
    <div class="question-number"><?=($i+1)?></div>
    <h3><?=e($r['prompt'])?></h3>
    <?php if($isPerBlockPointsMode): ?>
      <div class="flash <?=((int)$r['is_correct'])?'is-correct':'is-wrong'?>" style="font-size:18px;font-weight:900;text-align:center">
        <?=((int)$r['is_correct'])?'+1 бал':'0 балів'?>
      </div>
    <?php elseif($isViewMode): ?>
      <?php if($type==='flashcards' && trim((string)($r['correct_answer']??''))!==''): ?><p><b>Відповідь на звороті:</b> <?=e($r['correct_answer'])?></p><?php endif; ?>
      <p><b>Статус:</b> <?=e($r['given_answer']?:'Не переглянуто')?></p>
      <div class="flash <?=((int)$r['is_correct'])?'is-correct':'is-wrong'?>"><?=((int)$r['is_correct'])?'👁 Переглянуто':'Не переглянуто'?></div>
    <?php elseif($type==='pairs'): ?>
      <p><b>Результат:</b> <?=((int)$r['is_correct'])?'Пара знайдена':'Пару не знайдено'?></p>
      <div class="flash <?=((int)$r['is_correct'])?'is-correct':'is-wrong'?>"><?=((int)$r['is_correct'])?'✅ Знайдено':'❌ Не знайдено'?></div>
    <?php else: ?>
      <p><b>Ваш ответ:</b>
        <?php if(trim((string)$r['given_answer'])!==''): ?><?=e($r['given_answer'])?><?php else: ?><span class="muted">Нет ответа</span><?php endif; ?>
      </p>
      <p><b>Правильный ответ:</b> <?=e($r['correct_answer'])?></p>
      <div class="flash <?=((int)$r['is_correct'])?'is-correct':'is-wrong'?>"><?=((int)$r['is_correct'])?'✅ Правильно':'❌ Неправильно'?></div>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
</section>
<?php endif; ?>

<div class="qs-inline-actions" style="margin-top:20px">
  <a class="btn primary" href="<?=url('course/'.$courseId)?>">← Вернуться к курсу</a>
</div>
