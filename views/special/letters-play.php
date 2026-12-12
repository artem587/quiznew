<div class="letters-play-page" id="lettersPlay" data-total="<?=count($items)?>" data-quiz-id="<?=(int)$quiz['id']?>" data-check-url="<?=e(url('exercise-check'))?>" data-interaction-settings="<?=e(json_encode(qs_interaction_settings_for_row($quiz ?? [], 'letters'), JSON_UNESCAPED_UNICODE))?>">
  <div class="letters-play-hero">
    <a class="back" href="<?=url('course/'.$quiz['course_id'])?>">← До курсу</a>
    <span class="eyebrow">QUIZSPACE · LETTER CHALLENGE</span>
    <h1>🔤 <?=e($quiz['title'])?></h1>
    <p>Складіть правильну відповідь із перемішаних літер. Перетягуйте літери мишкою або пальцем у поле відповіді. Також можна натискати на плитки, щоб додати їх чи повернути назад.</p>
    <div class="letters-progress"><span id="lettersProgressText">Виконано 0 із <?=count($items)?></span><div class="letters-progress-track"><span id="lettersProgressFill"></span></div></div>
  </div>
  <form id="lettersAnswerForm" method="post" action="<?=url('attempt-save/'.$quiz['id'])?>" class="letters-question-list">
    <input type="hidden" name="csrf" value="<?=e(csrf())?>">
    <input type="hidden" name="mode" value="letters">
    <input type="hidden" name="answers" id="lettersAnswersPayload" value="[]">
    <?php foreach($items as $i=>$item): ?>
      <article class="letters-task-card" data-item-id="<?=(int)$item['id']?>">
        <div class="letters-task-head"><span class="letters-task-index"><?=sprintf('%02d',$i+1)?></span><div><span class="eyebrow">ЗАВДАННЯ <?=($i+1)?> / <?=count($items)?></span><h2>Яке це слово?</h2></div><span class="letters-task-state" aria-live="polite">Не розпочато</span></div>
        <?php if(trim((string)($item['prompt']??''))!==''): ?><p class="letters-clue"><?=nl2br(e($item['prompt']))?></p><?php endif; ?>
        <?php if(!empty($item['image_path'])): ?><div class="letters-image-frame"><img src="<?=e(asset_url($item['image_path']))?>" alt="Зображення-підказка" loading="lazy"></div><?php endif; ?>
        <div class="letters-answer-label"><span>ВАША ВІДПОВІДЬ</span><small>Перетягуйте сюди літери у правильному порядку</small></div>
        <div class="letters-answer-zone" aria-label="Складене слово" data-placeholder="Ваша відповідь з’явиться тут"></div>
        <div class="letters-tiles-label"><span>ПЕРЕМІШАНІ ЛІТЕРИ</span><small>Перетягніть у відповідь · ␣ — пробіл</small></div>
        <div class="letters-tile-bank" aria-label="Доступні літери">
          <?php foreach(($item['scrambled_letters']??[]) as $j=>$char): ?>
            <button type="button" class="letters-tile" data-tile-id="<?=$j?>" data-char="<?=e($char)?>" aria-label="<?=e($char===' '?'Пробіл':$char)?>"><?=e($char===' '?'␣':$char)?></button>
          <?php endforeach; ?>
        </div>
        <div class="letters-task-actions"><button type="button" class="btn ghost letters-clear">Очистити відповідь</button><button type="button" class="btn primary letters-check" data-check-letters disabled>✓ Перевірити результат</button><span class="letters-task-feedback exercise-check-feedback" data-check-feedback role="status" aria-live="polite"></span></div>
      </article>
    <?php endforeach; ?>
    <div class="letters-finish-card"><div><span class="eyebrow">ФІНІШ</span><h2>Перевіримо ваші відповіді?</h2><p>Результат з’явиться після завершення квізу.</p></div><button type="submit" class="btn primary" id="lettersFinish" disabled>Завершити квіз →</button><div class="letters-finish-notice" id="lettersFinishNotice" aria-live="polite"></div></div>
  </form>
</div>
<script src="<?=e(base_url().'/public/js/qs-drag-sort.js?v=7')?>"></script>
<script defer src="<?=e(base_url().'/public/js/letters-play.js?v=9')?>"></script>
