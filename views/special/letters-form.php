<?php
$isEdit=!empty($editId);
$postUrl=$isEdit?url('letters-quiz-edit/'.$editId):url('letters-create/'.$courseId);
?>
<div class="qs-game-shell letters-builder-shell">
  <div class="section-title">
    <div><span class="eyebrow">БУКВЕНА ГОЛОВОЛОМКА</span><h1><?=$isEdit?'Редагувати квіз':'Збери слово'?></h1><p class="muted">Додайте слово або словосполучення. Літери автоматично перемішаються для учня; пробіл також можна скласти окремою плиткою.</p></div>
    <a class="btn ghost" href="<?=url('course/'.$courseId)?>">← Назад</a>
  </div>
  <form method="post" action="<?=$postUrl?>" enctype="multipart/form-data" class="qs-game-builder letters-builder-form">
    <input type="hidden" name="csrf" value="<?=csrf()?>">
    <div class="card letters-title-card"><label>Тема / назва квізу<input name="quiz_title" required maxlength="180" value="<?=e($quiz['title']??'')?>" placeholder="Наприклад: Тварини — назви тварин"></label></div>
<?php $qsInteractionGameType='letters'; $qsInteractionSettings=qs_interaction_settings_for_row($quiz??null,'letters'); require __DIR__.'/../layout/interaction-settings.php'; ?>
    <div id="letterItems" class="letters-items">
      <?php foreach(($items??[]) as $i=>$item): ?>
        <article class="card letters-item-card" data-index="<?=$i?>">
          <div class="letters-item-head"><div><span class="letters-item-number">ЗАВДАННЯ <?=($i+1)?></span><strong>Слово або фраза</strong></div><button type="button" class="btn danger remove-letter-row" aria-label="Видалити завдання">✕</button></div>
          <input type="hidden" name="item_id[]" value="<?=(int)$item['id']?>">
          <input type="hidden" name="existing_image[]" value="<?=e($item['image_path']??'')?>">
          <label>Підказка <span class="muted">(необов’язково)</span><textarea name="prompt[]" rows="2" placeholder="Наприклад: A large grey animal with a trunk"><?=e($item['prompt']??'')?></textarea></label>
          <label>Правильне слово або словосполучення<textarea name="correct_answer[]" rows="2" required placeholder="Наприклад: elephant / solar system"><?=e($item['correct_answer']??'')?></textarea></label>
          <div class="letters-image-fields">
            <label>Зображення-підказка <span class="muted">(необов’язково)</span><input type="file" name="letter_image_<?=$i?>" accept="image/*"></label>
            <label>Або посилання на зображення<input type="url" name="image_url[]" placeholder="https://example.com/image.jpg"></label>
          </div>
          <?php if(!empty($item['image_path'])): ?><div class="letters-existing-image"><img src="<?=e(asset_url($item['image_path']))?>" alt="Поточне зображення"><label><input type="checkbox" name="remove_image[<?=$i?>]" value="1"> Видалити поточне зображення</label></div><?php endif; ?>
        </article>
      <?php endforeach; ?>
      <?php if(empty($items)): ?>
        <article class="card letters-item-card" data-index="0">
          <div class="letters-item-head"><div><span class="letters-item-number">ЗАВДАННЯ 1</span><strong>Слово або фраза</strong></div><button type="button" class="btn danger remove-letter-row" aria-label="Видалити завдання">✕</button></div>
          <input type="hidden" name="item_id[]" value=""><input type="hidden" name="existing_image[]" value="">
          <label>Підказка <span class="muted">(необов’язково)</span><textarea name="prompt[]" rows="2" placeholder="Наприклад: A large grey animal with a trunk"></textarea></label>
          <label>Правильне слово або словосполучення<textarea name="correct_answer[]" rows="2" required placeholder="Наприклад: elephant / solar system"></textarea></label>
          <div class="letters-image-fields"><label>Зображення-підказка <span class="muted">(необов’язково)</span><input type="file" name="letter_image_0" accept="image/*"></label><label>Або посилання на зображення<input type="url" name="image_url[]" placeholder="https://example.com/image.jpg"></label></div>
        </article>
      <?php endif; ?>
    </div>
    <div class="actions letters-builder-actions"><button type="button" class="btn ghost" id="addLetterItem">＋ Додати завдання</button><button type="submit" class="btn primary"><?=$isEdit?'Зберегти квіз':'Створити квіз'?></button></div>
  </form>
</div>
<script defer src="<?=e(base_url().'/public/js/letters-form.js?v=2')?>"></script>
