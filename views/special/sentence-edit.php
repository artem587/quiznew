<div class="section-title"><div><span class="eyebrow">КОНСТРУКТОР РЕЧЕНЬ</span><h1>Редагування</h1></div><a class="btn ghost" href="<?=url('course/'.$item['course_id'])?>">← Назад</a></div>
<form method="post" class="card form" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=csrf()?>">
<label>Підказка <span class="muted">(необов’язково)</span><textarea name="prompt"><?=e($item['prompt'])?></textarea></label>
<?php if(!empty($item['image_path'])): ?><img class="editor-image small" src="<?=e(asset_url((string)$item['image_path']))?>" alt=""><?php endif; ?>
<label>Зображення з комп’ютера<input type="file" name="image" accept="image/*" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>"></label>
<label>Правильне речення<textarea name="correct_sentence" required><?=e($item['correct_sentence'])?></textarea></label>
<button class="btn primary">Зберегти</button></form>