<div class="page-head">
  <div>
    <span class="eyebrow">ЗАПИТАННЯ → ВІДПОВІДЬ</span>
    <h1><?=e($quiz['title'])?></h1>
    <p class="muted">Для кожного запитання є два окремі поля: ліворуч — запитання, праворуч — варіанти відповіді. Оберіть одну правильну відповідь.</p>
  </div>
</div>
<form method="post" class="stack qa-play-list" id="qaPlayForm" data-check-url="<?=e(url('exercise-check'))?>" data-quiz-id="<?=(int)$quiz['id']?>">
  <input type="hidden" name="csrf" value="<?=csrf()?>">
  <input type="hidden" name="qa_question_ids" value="<?=e(json_encode($questionIds??array_map(static fn($x)=>(int)$x['id'],$items),JSON_UNESCAPED_UNICODE))?>">
  <?php foreach($items as $i=>$item): ?>
    <article class="card qa-play-card" data-question-id="<?=(int)$item['id']?>">
      <div class="qa-card-head">
        <div class="question-number"><?=($i+1)?></div>
        <div><span class="eyebrow">ЗАПИТАННЯ <?=$i+1?> ІЗ <?=count($items)?></span><p class="muted qa-option-hint">Оберіть один варіант відповіді</p></div>
      </div>
      <div class="qa-play-grid">
        <section class="qa-pane qa-question-pane" aria-label="Запитання">
          <div class="qa-pane-label"><span class="qa-pane-icon">?</span> ЗАПИТАННЯ</div>
          <?php if(!empty($item['image_path'])): ?><img class="qa-question-image" src="<?=e(asset_url($item['image_path']))?>" alt="Ілюстрація до запитання"><?php endif; ?>
          <h3><?=e($item['question_text'])?></h3>
        </section>
        <section class="qa-pane qa-answer-pane" aria-label="Варіанти відповіді">
          <div class="qa-pane-label"><span class="qa-pane-icon">✓</span> ВІДПОВІДЬ</div>
          <div class="qa-choice-list">
            <?php foreach($item['options'] as $option): ?>
              <label class="choice"><input type="radio" name="qa[<?=$item['id']?>]" value="<?=e($option)?>" required><span><?=e($option)?></span></label>
            <?php endforeach; ?>
          </div>
        </section>
      </div>
      <div class="exercise-check-row"><button type="button" class="btn primary qa-check-btn" data-check-question disabled>✓ Перевірити результат</button><span class="exercise-check-feedback" data-check-feedback role="status" aria-live="polite"></span></div>
    </article>
  <?php endforeach; ?>
  <div class="actions qa-submit-row"><button class="btn primary wide" id="qaSubmit" disabled>Завершити квиз</button><span class="muted">Перевірте кожне запитання перед завершенням.</span></div>
</form>
<script defer src="<?=e(base_url().'/public/js/special-qa-quiz-play-11.js')?>"></script>
