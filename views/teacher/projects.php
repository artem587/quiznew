<?php
$statusLabels=['draft'=>'Черновик · не отправлен','submitted'=>'Ожидает проверки','revision_requested'=>'Ожидает доработки','accepted'=>'Принят'];
$statusClasses=['draft'=>'is-draft','submitted'=>'is-submitted','revision_requested'=>'is-revision','accepted'=>'is-accepted'];
?>
<div class="page-head"><div><span class="eyebrow">CODE LAB</span><h1>Программные проекты учеников</h1><p class="muted">Откройте проект, чтобы посмотреть код и вложения, принять работу или вернуть её с комментарием.</p></div><a class="btn ghost" href="<?=url('teacher/courses')?>">← Кабинет</a></div>
<div class="student-project-list">
  <?php if(!$projects): ?><div class="card empty">Пока ученики не отправили вам проекты.</div><?php endif; ?>
  <?php foreach($projects as $p): $status=$p['review_status']??'draft'; ?>
    <a class="card material-card student-project-card" href="<?=url('teacher-project/'.$p['id'])?>">
      <span class="icon">👩‍💻</span>
      <div class="grow">
        <div class="student-project-card__heading"><h3><?=e($p['title'])?></h3><span class="project-status <?=e($statusClasses[$status]??'is-draft')?>"><?=e($statusLabels[$status]??'Черновик')?></span></div>
        <p><?=e($p['student_name'])?> · <?=e($p['student_email'])?></p>
        <p class="muted"><?=e(strtoupper($p['language']))?> · Обновлён <?=e($p['updated_at'])?></p>
        <?php if(!empty($p['submitted_at'])): ?><p class="muted">Отправлен: <?=e($p['submitted_at'])?></p><?php endif; ?>
      </div>
      <span class="student-project-open">Открыть →</span>
    </a>
  <?php endforeach; ?>
</div>
