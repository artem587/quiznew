<div class="page-head"><div><span class="eyebrow">ТЕСТ</span><h1><?=e($quizTitle)?></h1><p class="muted">Запитання відображаються по одному. Натискайте «Далі», щоб перейти до наступного.</p></div></div>
<form method="post" class="stack" id="quizForm" data-check-url="<?=e(url('exercise-check'))?>" data-quiz-id="<?= (int)($questions[0]['quiz_id']??0) ?>" data-check-mode="<?=e(($questions[0]['quiz_type']??'')==='true_false'?'true_false':'quiz')?>">
<input type="hidden" name="csrf" value="<?=csrf()?>">
<?php foreach($questions as $i=>$q): ?>
<div class="card quiz-question step-question" data-step="<?=$i?>" data-question-id="<?=(int)$q['id']?>" <?= $i===0?'':'hidden' ?>>
 <div class="quiz-question-heading"><div class="question-number"><?=$i+1?></div><div class="quiz-progress">Запитання <?=$i+1?> з <?=count($questions)?></div></div>
 <h3 class="quiz-question-prompt"><?=e($q['question_text'])?></h3>
 <?php if($q['image_path']): ?><img class="question-image" src="<?=e(asset_url($q['image_path']))?>"><?php endif;?>
 <?php foreach($q['answers'] as $a): ?>
 <label class="choice"><input type="radio" name="q[<?=$q['id']?>]" value="<?=e($a['answer_text'])?>"><span><?=e($a['answer_text'])?><?php if(!empty($a['image_path'])): ?><img class="choice-image" src="<?=e(asset_url($a['image_path']))?>" alt="Зображення варіанта" loading="lazy"><?php endif; ?></span></label>
 <?php endforeach; ?>
 <div class="exercise-check-row"><button type="button" class="btn primary check-question-btn" data-check-answer disabled>✓ Перевірити результат</button><span class="exercise-check-feedback" data-check-feedback role="status" aria-live="polite"></span></div>
 <div class="actions pager">
   <button type="button" class="btn ghost prevBtn" <?= $i===0?'disabled':'' ?>>← Назад</button>
   <button type="submit" class="btn ghost" name="finish_early" value="1" formnovalidate>Завершить досрочно</button>
   <?php if($i<count($questions)-1): ?><button type="button" class="btn primary nextBtn" disabled>Далее →</button><?php else: ?><button class="btn primary finish-question-btn" disabled>Завершить</button><?php endif; ?>
 </div>
</div>
<?php endforeach; ?>
</form>
<script defer src="<?=e(base_url().'/public/js/quiz-play-2.js')?>"></script>