<div class="page-head live-head">
<div>
<a class="back" href="<?=url('course/'.$courseId)?>">← Курс</a>
<span class="eyebrow">LIVE QUIZ</span>
<h1><?=!empty($edit)?'✏️ Редагування Live-квізу':'🎮 Створення Live-квізу'?></h1>
<p class="muted"><?=!empty($edit)?'Змініть питання, відповіді та час, після чого збережіть оновлену версію.':'Створіть квіз один раз. PIN і QR-код створюються окремо для кожного запуску.'?></p>
</div>
</div>

<form method="post" class="stack" id="live-builder" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?=csrf()?>">
<div class="card form live-question live-title-card">
<label>Назва квізу<input name="title" required value="<?=e($quiz['title']??'')?>" placeholder="Наприклад: English B1 — Present Simple"></label>
<label>Час за замовчуванням <span class="muted">(секунди, 5–120)</span><input id="live-default-time" type="number" name="default_time" value="<?=e($questions[0]['time_limit']??20)?>" min="5" max="120"></label>
</div>
<?php $qsInteractionGameType='live'; $qsInteractionSettings=qs_interaction_settings_for_row($quiz??null,'live'); require __DIR__.'/layout/interaction-settings.php'; ?>

<div id="live-questions" class="stack">
<?php if(!empty($questions)): foreach($questions as $i=>$q): ?>
<div class="card live-question" data-q="<?=$i?>">
<div class="section-title"><h3>Питання <?=$i+1?></h3><button type="button" class="btn danger" data-remove-q>🗑</button></div>
<label>Питання<textarea name="prompt[<?=$i?>]" required placeholder="Напишіть питання..."><?=e($q['prompt'])?></textarea></label>
<div class="stack">
  <label>Картинка з інтернету <span class="muted">(необов'язково)</span><input name="image_url[<?=$i?>]" type="url" value="<?=e($q['image_url'])?>" placeholder="https://example.com/image.jpg" inputmode="url"></label>
  <label>Картинка з комп'ютера <span class="muted">(необов'язково)</span><input type="file" name="image_file_<?=$i?>" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>" accept="image/*"></label>
</div>
<label>Час <span class="muted">(секунди)</span><input name="time_limit[<?=$i?>]" type="number" value="<?=e($q['time_limit'])?>" min="5" max="120"></label>
<div class="live-answers">
<div class="section-title"><b>Варіанти відповіді</b><div class="actions"><button type="button" class="btn ghost small" data-generate-a>⚡ Згенерувати 4 блоки</button><button type="button" class="btn ghost small" data-add-a>＋ Відповідь</button></div></div>
<div class="live-answer-list" data-answer-list>
<?php foreach(($q['answers']??[]) as $j=>$a): ?>
<div class="live-answer">
  <input type="hidden" name="answer_id[<?=$i?>][]" value="<?=(int)$a['id']?>">
  <input name="answer[<?=$i?>][]" value="<?=e($a['answer_text'])?>" placeholder="Варіант <?=$j+1?>" <?=$j<2?'required':''?>>
  <label class="radio"><input type="radio" name="correct[<?=$i?>]" value="<?=$j?>" <?=$a['is_correct']?'checked':''?>> правильна</label>
  <?php if(!empty($a['image_url'])): ?><img class="live-answer-editor-image" data-live-answer-image-preview src="<?=e(asset_url($a['image_url']))?>" alt="Зображення відповіді"><?php endif; ?>
  <input class="live-answer-image-url" type="url" name="answer_image_url[<?=$i?>][]" value="<?=e(preg_match('~^https?://~i',(string)($a['image_url']??''))?$a['image_url']:'')?>" placeholder="URL зображення">
  <input type="hidden" name="answer_image_clear[<?=$i?>][]" value="0">
  <label class="live-answer-image-upload">Файл<input type="file" name="answer_image_file_<?=$i?>_<?=$j?>" accept="image/*" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>"></label>
  <button type="button" class="icon-btn" data-remove-answer-image title="Прибрати зображення" <?=empty($a['image_url'])?'hidden':''?>>⌫</button>
  <button type="button" class="icon-btn" data-remove-a aria-label="Видалити відповідь">×</button>
</div>
<?php endforeach; ?>
</div></div>
</div>
<?php endforeach; else: ?>
<div class="card live-question" data-q="0">
<div class="section-title"><h3>Питання 1</h3><button type="button" class="btn danger" data-remove-q>🗑</button></div>
<label>Питання<textarea name="prompt[0]" required placeholder="Напишіть питання..."></textarea></label>
<div class="stack">
  <label>Картинка з інтернету <span class="muted">(необов'язково)</span><input name="image_url[0]" type="url" placeholder="https://example.com/image.jpg" inputmode="url"></label>
  <label>Картинка з комп'ютера <span class="muted">(необов'язково)</span><input type="file" name="image_file_0" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>" accept="image/*"></label>
</div>
<label>Час <span class="muted">(секунди)</span><input name="time_limit[0]" type="number" value="20" min="5" max="120"></label>
<div class="live-answers"><div class="section-title"><b>Варіанти відповіді</b><div class="actions"><button type="button" class="btn ghost small" data-generate-a>⚡ Згенерувати 4 блоки</button><button type="button" class="btn ghost small" data-add-a>＋ Відповідь</button></div></div><div class="live-answer-list" data-answer-list></div></div>
</div>
<?php endif; ?>
</div>

<div class="live-builder-actions">
<button type="button" class="btn ghost" id="add-live-q">＋ Додати питання</button>
<button class="btn primary"><?=!empty($edit)?'💾 Зберегти зміни':'🚀 Зберегти квіз'?></button>
</div>
</form>

<script defer src="<?=e(base_url().'/public/js/live-create-1.js')?>"></script>
