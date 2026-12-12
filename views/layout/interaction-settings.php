<?php
$qsInteractionGameType = $qsInteractionGameType ?? 'normal';
$qsInteractionSettings = is_array($qsInteractionSettings ?? null)
    ? $qsInteractionSettings
    : qs_default_interaction_settings((string)$qsInteractionGameType);
$qsInteractionLabels = [
    'allow_move' => 'Дозволити переміщення об’єктів (перетягування / вибір)',
    'allow_reorder' => 'Дозволити змінювати порядок об’єктів',
    'allow_swap' => 'Дозволити обмін двох обраних елементів місцями',
    'allow_cross_zone' => 'Дозволити переміщення між зонами (банк ↔ відповідь)',
    'allow_return' => 'Дозволити повернення елемента на вихідну позицію',
    'restrict_area' => 'Обмежувати переміщення межами ігрової області',
    'shuffle_on_start' => 'Випадкове розташування об’єктів під час запуску',
    'shuffle_renumber' => 'Перемішувати об’єкти зі зміною порядку нумерації',
];
?>
<details class="card qs-interaction-settings-card" data-interaction-settings-panel>
  <summary class="qs-interaction-settings-summary">
    <span>⚙️ Налаштування взаємодії з моделями</span>
    <small class="muted">Переміщення, обмін, повернення, перемішування</small>
  </summary>
  <div class="qs-interaction-settings-grid">
    <input type="hidden" name="interaction_settings_present" value="1">
    <?php foreach ($qsInteractionLabels as $key => $label): ?>
      <label class="inline-check qs-interaction-setting-item">
        <input type="checkbox" name="interaction_settings[<?=e($key)?>]" value="1" <?=!empty($qsInteractionSettings[$key])?'checked':''?>>
        <span><?=e($label)?></span>
      </label>
    <?php endforeach; ?>
  </div>
</details>
