<div class="qs-game-shell">
<div class="section-title"><div><span class="eyebrow">ВСТАВЛЕННЯ ПРОПУЩЕНОГО СЛОВА</span><h1>Редагувати квіз</h1><p class="muted">Змініть назву, речення, варіанти та спосіб відповіді.</p></div><a class="btn ghost" href="<?=url('course/'.$quiz['course_id'])?>">← Назад</a></div>
<form method="post" class="qs-game-builder" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=csrf()?>">
<div class="card"><label>Назва квізу<input name="quiz_title" required value="<?=e($quiz['title'])?>"></label></div>
<?php $qsInteractionGameType='fill'; $qsInteractionSettings=qs_interaction_settings_for_row($quiz??null,'fill'); require __DIR__.'/../layout/interaction-settings.php'; ?>
<div id="fillEditItems">
<?php foreach($items as $i=>$item):?>
<div class="card fill-item">
<div class="item-head"><b>#<?=($i+1)?></b><button type="button" class="btn danger remove-row">🗑</button></div>
<input type="hidden" name="items[<?=$i?>][id]" value="<?=$item['id']?>"><?php if(!empty($item['image_path'])): ?><img class="editor-image small" src="<?=e(asset_url((string)$item['image_path']))?>" alt=""><?php endif; ?><label>Зображення з комп’ютера<input type="file" name="fill_image_<?=$i?>" accept="image/*" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>"></label>
<label>Речення<textarea name="items[<?=$i?>][sentence_template]" required><?=e($item['sentence_template'])?></textarea></label>
<label>Правильна відповідь<input name="items[<?=$i?>][correct_answer]" required value="<?=e($item['correct_answer'])?>"></label>
<label>Спосіб відповіді<select name="items[<?=$i?>][answer_mode]"><option value="choice" <?=$item['answer_mode']==='choice'?'selected':''?>>Обрати слово</option><option value="drag" <?=$item['answer_mode']==='drag'?'selected':''?>>Перетягнути слово</option><option value="type" <?=$item['answer_mode']==='type'?'selected':''?>>Ввести самостійно</option></select></label>
<div class="options"><b>Підказки / варіанти відповіді (необов’язково)</b><?php foreach($item['options'] as $o):?><input name="items[<?=$i?>][options][]" value="<?=e($o['option_text'])?>"><?php endforeach;?><button type="button" class="btn ghost add-option">＋ Додати варіант</button></div>
</div>
<?php endforeach;?>
</div>
<div class="actions"><button type="button" class="btn ghost" id="addItem">＋ Додати речення</button><button class="btn primary">Зберегти квіз</button></div>
</form>
<script defer src="<?=e(base_url().'/public/js/special-fill-quiz-edit-9.js')?>"></script>