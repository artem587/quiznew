<?php
$attemptTypeLabels=[
  'quiz'=>'Звичайний тест','true_false'=>'Правда чи хиба','qa'=>'Питання → відповідь','fill'=>'Вставити пропущене слово',
  'sentence'=>'Складання речення','letters'=>'Скласти слово','flashcards'=>'Навчальні картки','bank'=>'Банк питань',
  'memory'=>'Закриті картки','pairs'=>'Знайди пари','matching'=>'Сопоставлення'
];
$assignmentLabels=['quiz'=>'Тест / інтерактивний квіз','memory'=>'Картки / пошук пар','matching'=>'Сопоставлення','roulette'=>'Рулетка','free'=>'Письмова / файлова робота','programming'=>'Програмування'];
$totalAssignments=count($studentAssignments??[]);
?>
<div class="page-head">
  <div>
    <a class="back" href="<?=url('students/'.$course['id'])?>">← До списку учнів</a>
    <span class="eyebrow">УЧЕНЬ · УСПІШНІСТЬ</span>
    <h1><?=e($student['name'])?></h1>
    <p class="muted"><?=e($student['email'])?> · <?=e($course['title'])?></p>
  </div>
  <a class="btn ghost" href="<?=url('free-submissions/'.$course['id'])?>">📥 Загальний журнал робіт</a>
</div>

<div class="stats" style="margin-bottom:20px">
  <div class="stat"><b><?=$totalAssignments?></b><span>призначено робіт</span></div>
  <div class="stat"><b><?=e($doneAssignments??0)?></b><span>виконано / надіслано</span></div>
  <div class="stat"><b><?=e($gradedAssignments??0)?></b><span>оцінено вручну</span></div>
  <div class="stat"><b><?=($averagePerformance??null)!==null?e($averagePerformance).'%':'—'?></b><span>середній результат</span></div>
</div>

<section class="content-section">
  <div class="section-title"><div><span class="eyebrow">CLASSROOM</span><h2>Усі призначені завдання</h2><p class="muted">Видно виконання, усі збережені спроби, правильні відповіді, роботи та оцінки.</p></div></div>
  <?php if(empty($studentAssignments)): ?>
    <div class="card empty"><h3>Завдань ще немає</h3><p class="muted">Викладач поки не призначив цьому учню роботи в межах курсу.</p></div>
  <?php else: ?>
    <div class="quiz-list-stack">
    <?php foreach($studentAssignments as $assignment):
      $isFree=($assignment['content_type']??'')==='free';
      $latest=$assignment['latest_attempt']??null;
      if($isFree){
        if(!empty($assignment['submission_id'])) $status=($assignment['grade']!==null&&$assignment['grade']!=='')?'Оцінено':'Надіслано · очікує перевірки';
        elseif(($assignment['workspace_status']??'')==='submitted') $status='Надіслано';
        elseif(!empty($assignment['workspace_id'])) $status='Збережено чернетку';
        else $status='Ще не здано';
      }elseif($latest){$status='Виконано · є результат';}
      elseif(($assignment['content_type']??'')==='roulette'){$status='Результат не записується';}
      else{$status='Ще не виконано';}
      $attemptType=$latest['display_type']??($latest['type']??'');
      $latestTotal=$latest?(int)($latest['answer_count']?:$latest['total']):0;
      $latestCorrect=$latest?(int)$latest['correct_count']:0;
      $isViewMode=in_array($attemptType,['memory','flashcards'],true);
      $latestMetricLabel=$isViewMode?'Переглянуто':($attemptType==='pairs'?'Знайдено пар':'Правильно');
      $files=[];
      if(!empty($assignment['attachment_path']))$files[]=['legacy'=>true,'id'=>(int)$assignment['submission_id'],'name'=>(string)($assignment['attachment_name']?:basename($assignment['attachment_path']))];
      foreach(($filesBySubmission[(int)($assignment['submission_id']??0)]??[]) as $file)$files[]=['legacy'=>false,'id'=>(int)$file['id'],'name'=>(string)$file['file_name']];
    ?>
      <article class="card" style="margin-bottom:14px">
        <div class="section-title" style="align-items:center">
          <div>
            <span class="eyebrow"><?=e($assignmentLabels[$assignment['content_type']]??'НАВЧАЛЬНЕ ЗАВДАННЯ')?> · #<?=e($assignment['assignment_id'])?></span>
            <h3><?=e($assignment['material_title']?:$assignment['assignment_label']?:'Завдання без назви')?></h3>
            <?php if(!empty($assignment['due_at'])): ?><p class="muted">Дедлайн: <?=e($assignment['due_at'])?></p><?php endif; ?>
          </div>
          <div class="actions" style="align-items:center;flex-wrap:wrap">
            <span class="pill"><?=e($status)?></span>
            <?php if($isFree&&!empty($assignment['submission_id'])&&$assignment['grade']!==null&&$assignment['grade']!==''): ?><span class="pill">Оцінка: <?=e($assignment['grade'])?> / 100</span>
            <?php elseif(!$isFree&&$latest&&$latestTotal>0): ?><span class="pill"><?=$latestMetricLabel?>: <?=$latestCorrect?> / <?=$latestTotal?> (<?=round($latestCorrect/$latestTotal*100)?>%)</span><?php endif; ?>
          </div>
        </div>

        <?php if($isFree): ?>
          <?php if(!empty($assignment['instructions'])): ?><div class="notice"><b>Умова:</b><br><?=nl2br(e($assignment['instructions']))?></div><?php endif; ?>
          <?php if(!empty($assignment['submission_id'])): ?>
            <p class="muted">Надіслано: <?=e($assignment['submitted_at']??'—')?></p>
            <?php if(trim((string)($assignment['answer_text']??''))!==''): ?>
              <h4><?=($assignment['answer_mode']??'')==='code'?'Код учня':'Відповідь учня'?></h4>
              <pre style="white-space:pre-wrap;overflow:auto;max-height:360px;padding:14px;background:var(--surface-2);border-radius:5px"><?=e($assignment['answer_text'])?></pre>
              <?php if(($assignment['answer_mode']??'')==='code'): ?><button type="button" class="btn ghost download-performance-text" data-filename="student-code-<?=$assignment['assignment_id']?>.<?=e(match($assignment['code_language']??'python'){'python'=>'py','javascript'=>'js','c'=>'c','cpp'=>'cpp','java'=>'java','html'=>'html',default=>'txt'})?>">⬇ Завантажити код</button><?php else: ?><button type="button" class="btn ghost download-performance-text" data-filename="student-answer-<?=$assignment['assignment_id']?>.txt">⬇ Завантажити відповідь</button><?php endif; ?>
            <?php endif; ?>
          <?php elseif(!empty($assignment['workspace_id'])): ?>
            <div class="notice">Є збережений проєкт-чернетка<?php if(!empty($assignment['draft_saved_at'])): ?> · <?=e($assignment['draft_saved_at'])?><?php endif; ?>. Роботу ще не відправлено на перевірку.</div>
            <?php if(trim((string)($assignment['draft_source_code']??''))!==''): ?><h4>Збережений код</h4><pre style="white-space:pre-wrap;overflow:auto;max-height:300px"><?=e($assignment['draft_source_code'])?></pre><?php endif; ?>
          <?php else: ?><p class="muted">Учень ще не надіслав відповідь або файл.</p><?php endif; ?>
          <?php if($files): ?>
            <h4>Вкладені файли</h4><div class="actions" style="flex-wrap:wrap">
              <?php foreach($files as $file): $downloadUrl=$file['legacy']?'free-submission-file/'.$file['id']:'free-submission-attachment/'.$file['id'];$previewUrl=$file['legacy']?'free-submission-preview-single/'.$file['id']:'free-submission-preview/'.$file['id'];$previewable=in_array(strtolower(pathinfo($file['name'],PATHINFO_EXTENSION)),['pdf','png','jpg','jpeg','gif','webp','txt','md','csv','json','xml','py','c','h','cpp','hpp','java','js','ts','css'],true); ?>
                <?php if($previewable): ?><a class="btn ghost" target="_blank" rel="noopener" href="<?=url($previewUrl)?>">👁 <?=e($file['name'])?></a><?php endif; ?>
                <a class="btn ghost" href="<?=url($downloadUrl)?>">⬇ <?=e($file['name'])?></a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if(!empty($assignment['submission_id'])): ?>
            <div class="notice" style="margin-top:12px"><b>Оцінка:</b> <?=($assignment['grade']!==null&&$assignment['grade']!=='')?e($assignment['grade']).' / 100':'Ще не виставлена'?><?php if(!empty($assignment['teacher_feedback'])): ?><br><b>Коментар викладача:</b><br><?=nl2br(e($assignment['teacher_feedback']))?><?php endif; ?></div>
          <?php endif; ?>
          <div class="actions" style="margin-top:12px"><a class="btn primary" href="<?=url('free-submissions/'.$course['id'].'#assignment-'.$assignment['assignment_id'].'-student-'.$student['id'])?>">Відкрити перевірку в журналі →</a></div>
        <?php else: ?>
          <?php if($assignment['attempts']): ?>
            <h4>Спроби учня</h4><div class="table-wrap"><table><thead><tr><th>Дата</th><th>Правильні відповіді / виконання</th><th>Результат</th><th></th></tr></thead><tbody>
              <?php foreach($assignment['attempts'] as $attempt): $total=(int)($attempt['answer_count']?:$attempt['total']);$correct=(int)$attempt['correct_count'];$displayType=$attempt['display_type']??($attempt['type']??'');$viewMode=in_array($displayType,['memory','flashcards'],true);$metricLabel=$viewMode?'Переглянуто':($displayType==='pairs'?'Знайдено пар':'Правильно');$percent=$total>0?round($correct/$total*100):0; ?>
                <tr><td><?=e($attempt['created_at']??'—')?></td><td><?=$metricLabel?>: <b><?=$correct?> / <?=$total?></b></td><td><b><?=$percent?>%</b></td><td><a class="btn ghost small" href="<?=url('analytics-attempt/'.$course['id'].'/'.$student['id'].'/'.$attempt['id'])?>">Детальні відповіді →</a></td></tr>
              <?php endforeach; ?>
            </tbody></table></div>
            <?php if($isViewMode): ?><p class="muted">Для карток це кількість переглянутих елементів, а не автоматична перевірка знань.</p><?php elseif($attemptType==='pairs'): ?><p class="muted">Показано фактично знайдені пари; кожна правильна пара зараховується один раз.</p><?php else: ?><p class="muted">Кількість правильних відповідей рахується зі збережених відповідей учня.</p><?php endif; ?>
          <?php elseif(($assignment['content_type']??'')==='roulette'): ?><div class="notice">Рулетка є випадковою активністю і не зберігає правильні відповіді або спроби, тому відсоток успішності для неї не формується.</div>
          <?php else: ?><p class="muted">У журналі не знайдено збереженої спроби. Якщо учень уже проходив квест, перевірте, чи завершив він гру кнопкою «Завершити», чи був авторизований під цим акаунтом і чи є запис у таблиці <code>attempts</code>.</p><?php endif; ?>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<script>
(() => {
  document.querySelectorAll('.download-performance-text').forEach(button => {
    button.addEventListener('click', () => {
      const pre = button.parentElement.querySelector('pre');
      if (!pre) return;
      const blob = new Blob([pre.innerText || pre.textContent || ''], {type:'text/plain;charset=utf-8'});
      const href = URL.createObjectURL(blob);
      const link = document.createElement('a'); link.href = href; link.download = button.dataset.filename || 'student-work.txt';
      document.body.append(link); link.click(); link.remove(); URL.revokeObjectURL(href);
    });
  });
})();
</script>
