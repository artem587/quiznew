<div class="qs-game-shell">
<div class="section-title"><div><span class="eyebrow">ІНТЕРАКТИВНИЙ КВІЗ</span><h1>Вставлення пропущеного слова</h1><p class="muted">Спочатку вкажіть назву квізу, а потім додавайте речення.</p></div><a class="btn ghost" href="<?=url('course/'.$courseId)?>">← Назад</a></div>
<form method="post" enctype="multipart/form-data" class="qs-game-builder"><input type="hidden" name="csrf" value="<?=csrf()?>">
<div class="card"><label>Тема / назва квізу<input name="quiz_title" required></label></div>
<?php $qsInteractionGameType='fill'; $qsInteractionSettings=qs_interaction_settings_for_row($quiz??null,'fill'); require __DIR__.'/../layout/interaction-settings.php'; ?>
<div class="card fill-import-card">
<div class="section-title"><h3>⚡ Швидке імпортування завдань</h3></div>
<p class="muted">Додавайте по одному завданню в рядок у форматі <code>Речення | правильна відповідь | неправильні варіанти через кому</code> або скопіюйте стовпці з таблиці. Якщо в реченні немає <code>___</code>, система спробує замінити правильну відповідь пропуском.</p>
<textarea id="fillImportText" rows="8" placeholder="I ___ from Canada. | am | are, is, was, were, will be"></textarea>
<div class="actions"><button type="button" class="btn ghost" id="fillImportBtn">Імпортувати завдання</button><span id="fillImportStatus" class="muted" role="status" aria-live="polite"></span></div>
</div>
<div id="fillItems">
<div class="card fill-item"><input type="hidden" name="item_id[]" value=""><div class="item-head"><b>#1</b><button type="button" class="btn danger remove-row" style="display:none">🗑</button></div>
<label>Зображення з комп’ютера<input type="file" name="fill_image_0" accept="image/*" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>"></label>
<label>Речення<textarea class="sentence-input" name="sentence_template[]" required placeholder="I go to school every day."></textarea></label>
<div class="insert-tools"><span class="muted">Поставте курсор у потрібне місце та вставте пропуск у речення:</span><button type="button" class="btn ghost insert-blank">＋ Вставити пропуск</button></div>
<div class="blank-preview">Попередній перегляд: <span></span></div>
<label>Правильна відповідь<input name="correct_answer[]" required></label>
<label>Спосіб відповіді<select name="answer_mode[]"><option value="choice">Обрати слово</option><option value="drag">Перетягнути слово</option><option value="type">Ввести відповідь самостійно</option></select></label>
<div class="options"><b>Підказки / варіанти відповіді (необов’язково)</b><div class="option-list"><input name="options[0][]" placeholder="Варіант 1 (необов’язково)"><input name="options[0][]" placeholder="Варіант 2 (необов’язково)"></div><button type="button" class="btn ghost add-option">＋ Додати варіант</button></div>
</div></div>
<div class="actions"><button type="button" class="btn ghost" id="addFill">＋ Додати речення</button><button class="btn primary">Створити квіз</button></div>
</form>
<script defer src="<?=e(base_url().'/public/js/special-fill-form-7.js?v=11')?>"></script>
