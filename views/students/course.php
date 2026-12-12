<div class="page-head">
  <div><a class="back" href="<?=url('course/'.$courseId)?>">← До курсу</a><h1>Учні курсу</h1><p class="muted">Натисніть на ім’я учня або відкрийте його успішність, щоб переглянути всі завдання, спроби та оцінки.</p></div>
  <a class="btn primary" href="<?=url('course-mail/'.$courseId)?>">✉ Написати учням</a>
</div>
<form class="card inline-form" method="post">
  <input type="hidden" name="csrf" value="<?=csrf()?>">
  <input name="email" type="email" placeholder="Email зареєстрованого учня" required>
  <button class="btn primary">＋ Додати</button>
</form>
<div class="card table-wrap">
  <table>
    <thead><tr><th>Учень</th><th>Email</th><th>Статус</th><th>Успішність</th></tr></thead>
    <tbody>
    <?php foreach($students as $s): $performanceUrl=url('analytics-student/'.$courseId.'/'.(int)$s['id']); ?>
      <tr>
        <td><a href="<?=e($performanceUrl)?>"><b><?=e($s['name'])?></b></a></td>
        <td><?=e($s['email'])?></td>
        <td><span class="pill"><?=e($s['status'])?></span></td>
        <td><a class="btn primary small" href="<?=e($performanceUrl)?>">📊 Успішність</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if(empty($students)): ?><tr><td colspan="4" class="muted">У курсі поки немає учнів.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
