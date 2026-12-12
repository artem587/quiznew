<div class="qs-game-shell">
<div class="section-title"><div><span class="eyebrow">ІНТЕРАКТИВНИЙ КВІЗ</span><h1>Відновлення порядку слів</h1><p class="muted">Спочатку вкажіть назву квізу, а потім додавайте речення.</p></div><a class="btn ghost" href="<?=url('course/'.$courseId)?>">← Назад</a></div>
<form method="post" enctype="multipart/form-data" class="qs-game-builder">
<input type="hidden" name="csrf" value="<?=csrf()?>">
<div class="card"><label>Тема / назва квізу<input name="quiz_title" required placeholder="Наприклад: Present Simple — порядок слов"></label></div>
<?php $qsInteractionGameType='sentence'; $qsInteractionSettings=qs_interaction_settings_for_row($quiz??null,'sentence'); require __DIR__.'/../layout/interaction-settings.php'; ?>
<div id="sentenceItems">
<div class="card sentence-item"><input type="hidden" name="item_id[]" value=""><div class="item-head"><b>#1</b></div>
<label>Зображення з комп’ютера<input type="file" name="sentence_image_0" accept="image/*" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>"></label>
<label>Підказка <span class="muted">(необов’язково)</span><textarea name="prompt[]" placeholder="Необязательно: додайте пояснення для учня"></textarea></label>
<label>Правильне речення<textarea name="correct_sentence[]" required placeholder="I usually go to school."></textarea></label>

</div>
</div>
<div class="actions"><button type="button" class="btn ghost" id="addSentence">＋ Додати</button><button type="submit" class="btn primary">Створити квіз</button></div>
</form>
</div>
<script defer src="<?=e(base_url().'/public/js/special-sentence-form-5.js')?>"></script>