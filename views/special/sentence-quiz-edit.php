<div class="qs-game-shell">
<div class="section-title"><div><span class="eyebrow">ВІДНОВЛЕННЯ ПОРЯДКУ СЛІВ</span><h1>Редагувати квіз</h1><p class="muted">Усі речення цього квізу редагуються тут. Озвучення в цьому режимі немає.</p></div><a class="btn ghost" href="<?=url('course/'.$quiz['course_id'])?>">← Назад</a></div>
<form method="post" class="qs-game-builder" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=csrf()?>">
<div class="card"><label>Назва квізу<input name="quiz_title" value="<?=e($quiz['title'])?>" required></label></div>
<?php $qsInteractionGameType='sentence'; $qsInteractionSettings=qs_interaction_settings_for_row($quiz??null,'sentence'); require __DIR__.'/../layout/interaction-settings.php'; ?>
<div id="sentenceItems">
<?php foreach($items as $i=>$item):?><div class="card sentence-item"><div class="item-head"><b>#<?=($i+1)?></b><button type="button" class="btn danger remove-row">🗑</button></div><input type="hidden" name="item_id[]" value="<?=$item['id']?>"><?php if(!empty($item['image_path'])): ?><img class="editor-image small" src="<?=e(asset_url((string)$item['image_path']))?>" alt=""><?php endif; ?><label>Зображення з комп’ютера<input type="file" name="sentence_image_<?=$i?>" accept="image/*" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>"></label><label>Підказка <span class="muted">(необов’язково)</span><textarea name="prompt[]"><?=e($item['prompt'])?></textarea></label><label>Правильне речення<textarea name="correct_sentence[]" required><?=e($item['correct_sentence'])?></textarea></label></div><?php endforeach;?>
</div>
<div class="actions"><button type="button" class="btn ghost" id="addSentence">＋ Додати речення</button><button class="btn primary">Зберегти квіз</button></div>
</form>
<script defer src="<?=e(base_url().'/public/js/special-sentence-quiz-edit-4.js')?>"></script>