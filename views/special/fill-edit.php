<div class="section-title"><div><span class="eyebrow">ВСТАВИТИ ПРОПУЩЕНЕ СЛОВО</span><h1>Редагування</h1></div><a class="btn ghost" href="<?=url('course/'.$item['course_id'])?>">← Назад</a></div>
<form method="post" enctype="multipart/form-data" class="card form"><input type="hidden" name="csrf" value="<?=csrf()?>">
<label>Речення<textarea name="sentence_template" required><?=e($item['sentence_template'])?></textarea></label>
<label>Спосіб відповіді<select name="answer_mode"><option value="choice" <?=($item["answer_mode"]??"choice")==="choice"?"selected":""?>>Обрати слово</option><option value="drag" <?=($item["answer_mode"]??"choice")==="drag"?"selected":""?>>Перетягнути слово</option><option value="type" <?=($item["answer_mode"]??"choice")==="type"?"selected":""?>>Ввести самостійно</option></select></label><label>Правильна відповідь<input name="correct_answer" required value="<?=e($item['correct_answer'])?>"></label>
<div class="options"><b>Варианты</b><?php foreach($item['options']??[] as $o):?><input name="option[]" value="<?=e($o['option_text'])?>"><?php endforeach;?></div>
<?php if(!empty($item['image_path'])): ?><img class="editor-image small" src="<?=e(asset_url((string)$item['image_path']))?>" alt=""><?php endif; ?>
<label>Зображення з комп’ютера<input type="file" name="image" accept="image/*" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>"></label>
<label>Посилання на аудіо<input name="audio_url" value="<?=e($item['audio_url']??'')?>"></label>
<label>Завантажити аудіофайл<input type="file" name="audio_file" accept="audio/*"></label>
<div class="audio-tools"><button type="button" class="btn ghost speak">🔊 Озвучить</button><button type="button" class="btn ghost gtranslate">🌐 Google</button></div>
<button class="btn primary">Зберегти</button></form>
<script defer src="<?=e(base_url().'/public/js/special-fill-edit.js')?>"></script>