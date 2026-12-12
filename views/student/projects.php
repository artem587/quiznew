<?php
$statusLabels=['draft'=>'Черновик','submitted'=>'Отправлен на проверку','revision_requested'=>'Нужны исправления','accepted'=>'Принят'];
$statusClasses=['draft'=>'is-draft','submitted'=>'is-submitted','revision_requested'=>'is-revision','accepted'=>'is-accepted'];
?>
<div class="page-head">
  <div><span class="eyebrow">CODE LAB</span><h1>Мои программные проекты</h1><p class="muted">Сохраняйте свои программы, прикрепляйте файлы и отправляйте проекты учителю на проверку.</p></div>
  <a class="btn ghost" href="<?=url('home')?>">← Назад</a>
</div>

<form method="post" enctype="multipart/form-data" class="card form student-project-form">
  <input type="hidden" name="csrf" value="<?=csrf()?>">
  <h2>＋ Новый проект</h2>
  <label>Название проекта<input name="title" required maxlength="180" placeholder="Например, Калькулятор"></label>
  <label>Язык программирования
    <select name="language"><option value="python">Python</option><option value="javascript">JavaScript</option><option value="c">C</option><option value="cpp">C++</option><option value="java">Java</option><option value="html">HTML game (browser)</option></select>
  </label>
  <label>Начальный код<textarea name="source_code" spellcheck="false" placeholder="# Начните писать программу"></textarea></label>
  <label>Файлы проекта (необязательно)<input type="file" name="attachments[]" multiple accept=".txt,.md,.pdf,.doc,.docx,.odt,.png,.jpg,.jpeg,.gif,.webp,.py,.c,.h,.cpp,.hpp,.java,.js,.ts,.html,.css,.json,.xml,.csv,.xlsx,.zip"></label>
  <p class="muted">Можно добавить исходные файлы, документацию, изображения и архив проекта. До 50 МБ на файл.</p>
  <button class="btn primary" type="submit">Создать проект</button>
</form>

<div class="section-title student-project-list-heading"><div><h2>Мои проекты</h2><p class="muted">Откройте любой проект, чтобы продолжить работу или отправить его на проверку.</p></div></div>
<div class="student-project-list">
  <?php if(!$projects): ?><div class="card empty">Пока нет сохранённых проектов. Создайте первый выше.</div><?php endif; ?>
  <?php foreach($projects as $p): $status=$p['review_status']??'draft'; ?>
    <a class="card material-card student-project-card" href="<?=url('student-project/'.$p['id'])?>">
      <span class="icon">💻</span>
      <div class="grow">
        <div class="student-project-card__heading"><h3><?=e($p['title'])?></h3><span class="project-status <?=e($statusClasses[$status]??'is-draft')?>"><?=e($statusLabels[$status]??'Черновик')?></span></div>
        <p class="muted"><?=e(strtoupper($p['language']))?> · Обновлён <?=e($p['updated_at'])?> · Файлов: <?= (int)($p['file_count']??0) ?></p>
        <p class="muted"><?php if($p['teacher_name']): ?>Учитель: <?=e($p['teacher_name'])?><?php else: ?>Учитель ещё не выбран<?php endif; ?></p>
      </div>
      <span class="student-project-open">Открыть →</span>
    </a>
  <?php endforeach; ?>
</div>
