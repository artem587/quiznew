<?php
$type=(string)($attempt['type']??'');
$isViewMode=in_array($type,['memory','flashcards'],true);
$metricLabel=$isViewMode?'Переглянуто':($type==='pairs'?'Знайдено пар':'Правильно');
$correctCount=(int)($attempt['correct_count']??$attempt['score']??0);
$totalCount=(int)($attempt['answer_count']??$attempt['total']??0);
$percent=$totalCount>0?round($correctCount/$totalCount*100):0;
$attemptTypeLabels=['pairs'=>'Знайди однакові пари','memory'=>'Закриті картки','letters'=>'Скласти слово','matching'=>'Сопоставлення','qa'=>'Питання → відповідь','fill'=>'Вставити пропущене слово','sentence'=>'Складання речення','flashcards'=>'Навчальні картки','quiz'=>'Тест','true_false'=>'Правда чи хиба','bank'=>'Банк питань'];
?>
<div class="page-head">
  <div>
    <a class="back" href="<?=url('analytics-student/'.$courseId.'/'.$studentId)?>">← До успішності учня</a>
    <span class="eyebrow">ДЕТАЛЬНИЙ РЕЗУЛЬТАТ</span>
    <h1><?=e($attempt['student_name'])?> — <?=e($attemptTypeLabels[$type]??$type)?></h1>
    <p class="muted"><?=e($attempt['course_title'])?> · <?=e($attempt['created_at']??'')?> </p>
  </div>
</div>
<div class="stats" style="margin-bottom:20px">
  <div class="stat"><b><?=$correctCount?> / <?=$totalCount?></b><span><?=e($metricLabel)?></span></div>
  <div class="stat"><b><?=$percent?>%</b><span>результат спроби</span></div>
</div>
<section class="card">
  <h2>Відповіді</h2>
  <?php if(!$answers): ?><p class="muted">Деталі відповідей для цієї спроби не збережені.</p>
  <?php else: ?><div class="stack">
    <?php foreach($answers as $i=>$a):
      $isDone=(int)$a['is_correct']===1;
      $rowStatus=$isViewMode?($isDone?'Переглянуто':'Не переглянуто'):($type==='pairs'?($isDone?'Пара знайдена':'Пару не знайдено'):($isDone?'Правильно':'Неправильно'));
    ?>
      <article class="card" style="border-left:5px solid <?=$isDone?'#16a34a':'#dc2626'?>">
        <h3><?=($i+1)?>. <?=e($a['prompt'])?></h3>
        <p><b><?=($isViewMode?'Статус перегляду':'Відповідь учня')?>:</b> <?=e($a['given_answer']?:'—')?></p>
        <?php if(!$isViewMode&&$type!=='pairs'): ?><p><b>Правильна відповідь:</b> <?=e($a['correct_answer']?:'—')?></p><?php endif; ?>
        <p><b><?=$rowStatus?></b></p>
      </article>
    <?php endforeach; ?>
  </div><?php endif; ?>
</section>
