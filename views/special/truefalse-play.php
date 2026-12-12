<div class="page-head"><div><span class="eyebrow">ПРАВДА ЧИ ХИБА</span><h1><?=e($quiz['title'])?></h1><p class="muted">Усі твердження знаходяться в одному квізі.</p></div></div>
<div class="stack" id="truefalsePlay" data-check-url="<?=e(url('exercise-check'))?>" data-quiz-id="<?=(int)$quiz['id']?>">
<?php
$groups=[];
foreach($rows as $r){$groups[$r['id']][]=$r;}
$i=0; $total=count($groups);
foreach($groups as $qid=>$answers): $i++; $question=$answers[0]; $correct=''; foreach($answers as $a){if((int)$a['is_correct'])$correct=$a['answer_text'];}
?>
<div class="card quiz-question" data-question-id="<?=(int)$qid?>">
<div class="question-number"><?=$i?></div>
<h3><?=e($question['question_text'])?></h3>
<div class="option-grid">
<button type="button" class="btn ghost tf-btn" data-value="True">Правда</button>
<button type="button" class="btn ghost tf-btn" data-value="False">Хиба</button>
</div>
<div class="exercise-check-row"><button type="button" class="btn primary tf-check" disabled>✓ Перевірити результат</button><span class="flash tf-result exercise-check-feedback" hidden role="status" aria-live="polite"></span></div>
</div>
<?php endforeach;?>
<div class="qs-inline-actions">
<a class="btn primary" href="<?=url('course/'.$quiz['course_id'])?>">← До курсу</a>
</div>
</div>
<script defer src="<?=e(base_url().'/public/js/special-truefalse-play-10.js')?>"></script>
