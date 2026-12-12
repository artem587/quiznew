<?php
$assignmentTypeLabels = [
    'quiz' => 'Тест / інтерактивний квіз',
    'flashcards' => 'Картки',
    'memory' => 'Закриті картки / пари',
    'matching' => 'Сопоставлення',
    'roulette' => 'Рулетка',
    'bank' => 'Банк питань',
    'free' => 'Письмова / файлова робота',
];
$totalAssigned = count($submissions ?? []);
$totalSubmitted = 0;
$totalGraded = 0;
$totalAttempted = 0;
foreach (($submissions ?? []) as $item) {
    if (($item['content_type'] ?? '') === 'free') {
        if (!empty($item['submission_id'])) $totalSubmitted++;
        if (!empty($item['submission_id']) && $item['grade'] !== null) $totalGraded++;
    } elseif (!empty($item['attempts'])) {
        $totalAttempted++;
    }
}
?>
<div class="page-head">
  <div>
    <a class="back" href="<?=url('course/'.$courseId)?>">← До курсу</a>
    <span class="eyebrow">CLASSROOM · GRADEBOOK</span>
    <h1>Роботи та оцінки учнів</h1>
    <p class="muted">Курс: <?=e($courseTitle)?></p>
  </div>
  <a class="btn primary" href="<?=url('assignment-create/'.$courseId)?>">＋ Призначити роботу</a>
</div>

<div class="stats" style="margin-bottom:20px">
  <div class="stat"><b><?=$totalAssigned?></b><span>призначень учням</span></div>
  <div class="stat"><b><?=$totalSubmitted?></b><span>надіслано відповідей і робіт</span></div>
  <div class="stat"><b><?=$totalGraded?></b><span>оцінено вручну</span></div>
  <div class="stat"><b><?=$totalAttempted?></b><span>є результати тестів</span></div>
</div>

<?php if (empty($submissions)): ?>
  <div class="card empty">
    <div class="icon">📭</div>
    <h2>Поки немає призначених робіт</h2>
    <p class="muted">Коли ви призначите учням тест, інтерактивну або письмову роботу, вона з'явиться тут.</p>
    <a class="btn primary" href="<?=url('assignment-create/'.$courseId)?>">Призначити першу роботу</a>
  </div>
<?php else: ?>
  <?php $lastAssignment = 0; foreach ($submissions as $s): ?>
    <?php if ($lastAssignment !== (int)$s['assignment_id']): ?>
      <?php if ($lastAssignment !== 0): ?></div></section><?php endif; ?>
      <?php $lastAssignment = (int)$s['assignment_id']; ?>
      <section class="content-section">
        <div class="section-title">
          <div>
            <span class="eyebrow"><?=e(($s['content_type'] ?? '') === 'free' && (($s['assignment_kind'] ?? '') === 'programming' || ($s['answer_mode'] ?? '') === 'code') ? 'ПРОГРАМУВАННЯ · CODE LAB' : ($assignmentTypeLabels[$s['content_type']] ?? 'НАВЧАЛЬНЕ ЗАВДАННЯ'))?> · ЗАВДАННЯ #<?=$lastAssignment?></span>
            <h2><?=e($s['title'] ?: $s['assignment_label'] ?: 'Завдання без назви')?></h2>
            <?php if (!empty($s['due_at'])): ?><p class="muted">Дедлайн: <?=e($s['due_at'])?></p><?php endif; ?>
            <?php if (($s['content_type'] ?? '') === 'free' && !empty($s['instructions'])): ?><p><?=nl2br(e($s['instructions']))?></p><?php endif; ?>
          </div>
          <span class="pill">Призначено учням: <?=count(array_filter($submissions, static fn($row) => (int)$row['assignment_id'] === $lastAssignment))?></span>
        </div>
        <div class="quiz-list-stack">
    <?php endif; ?>

    <?php
      $isFree = ($s['content_type'] ?? '') === 'free';
      $attempts = $s['attempts'] ?? [];
      $latestAttempt = $attempts[0] ?? null;
      if ($isFree) {
          if (!empty($s['submission_id'])) $statusText = $s['grade'] !== null ? 'Оцінено' : 'Очікує перевірки';
          elseif (!empty($s['workspace_id'])) $statusText = 'Чернетка';
          else $statusText = 'Ще не здано';
      } elseif ($latestAttempt) {
          $statusText = 'Є результат';
      } elseif (($s['content_type'] ?? '') === 'roulette') {
          $statusText = 'Результат не зберігається';
      } else {
          $statusText = 'Ще не виконано';
      }
    ?>
    <article class="card" id="assignment-<?=e($s['assignment_id'])?>-student-<?=e($s['student_id'])?>" style="margin-bottom:14px">
      <div class="section-title" style="align-items:center">
        <div>
          <h3><?=e($s['student_name'] ?? 'Учень')?></h3>
          <p class="muted"><?=e($s['student_email'] ?? '')?></p>
        </div>
        <div class="actions" style="align-items:center">
          <span class="pill"><?=e($statusText)?></span>
          <?php if ($isFree && !empty($s['submission_id']) && $s['grade'] !== null): ?>
            <span class="pill">Оцінка: <?=e($s['grade'])?> / 100</span>
          <?php elseif (!$isFree && $latestAttempt):
            $attemptTotal=(int)($latestAttempt['answer_count']??$latestAttempt['total']??0);
            $attemptCorrect=(int)($latestAttempt['correct_count']??$latestAttempt['score']??0);
            $attemptMode=(string)($latestAttempt['display_type']??$latestAttempt['type']??'');
            $attemptViewMode=in_array($attemptMode,['memory','flashcards'],true);
            $attemptMetricLabel=$attemptViewMode?'Переглянуто':($attemptMode==='pairs'?'Знайдено пар':'Правильно');
            $attemptPercent=$attemptTotal>0?round($attemptCorrect/$attemptTotal*100):0;
          ?>
            <span class="pill"><?=$attemptMetricLabel?>: <?=$attemptCorrect?> / <?=$attemptTotal?> (<?=$attemptPercent?>%)</span>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($isFree): ?>
        <?php if (empty($s['submission_id']) && empty($s['workspace_id'])): ?>
          <p class="muted">Учень ще не надіслав відповідь або файл.</p>
        <?php elseif (empty($s['submission_id']) && !empty($s['workspace_id'])): ?>
          <div class="notice">Збережено лише чернетку<?=!empty($s['draft_saved_at'])?' · '.e($s['draft_saved_at']):''?>. Учень ще не натиснув «Надіслати викладачу».</div>
        <?php else: ?>
          <p class="muted">Надіслано: <?=e($s['submitted_at'] ?? '—')?></p>
        <?php endif; ?>

        <?php if (($s['answer_mode'] ?? 'text') === 'code' && trim((string)($s['answer_text'] ?? '')) !== ''): ?>
          <h4>Код учня</h4>
          <textarea class="student-code-source" rows="14" readonly style="width:100%;font-family:ui-monospace,monospace"><?=e($s['answer_text'])?></textarea>
          <div class="actions" style="margin:8px 0"><button type="button" class="btn ghost download-student-code">⬇ Завантажити вихідний код</button></div>
          <div class="actions" style="margin:10px 0">
            <label>Мова виконання
              <select class="student-code-language">
                <?php foreach (['python'=>'Python','javascript'=>'JavaScript','c'=>'C','cpp'=>'C++','java'=>'Java','html'=>'HTML'] as $code=>$label): ?>
                  <option value="<?=e($code)?>" <?=($s['code_language'] ?? 'python') === $code ? 'selected' : ''?>><?=e($label)?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <button type="button" class="btn primary run-student-code">▶ Запустити код</button>
          </div>
          <textarea class="student-code-stdin" hidden><?=e($s['stdin_data'] ?? '')?></textarea>
          <pre class="student-code-output" style="white-space:pre-wrap;min-height:38px"></pre>
          <div class="student-code-plots code-lab-plots"></div>
          <div class="student-code-preview code-game-preview" hidden style="margin-top:12px">
            <iframe title="HTML-перегляд роботи учня" sandbox="allow-scripts allow-pointer-lock allow-modals allow-forms allow-downloads" style="width:100%;min-height:420px;border:1px solid var(--line);border-radius:5px;background:#fff"></iframe>
          </div>
        <?php elseif (trim((string)($s['answer_text'] ?? '')) !== ''): ?>
          <h4>Відповідь учня</h4>
          <div class="free-task-instructions" style="white-space:normal"><?=nl2br(e($s['answer_text']))?></div>
          <button type="button" class="btn ghost download-student-answer" style="margin-top:8px">⬇ Завантажити відповідь (.txt)</button>
        <?php endif; ?>

        <?php
          $shownPaths = [];
          $legacyPath = (string)($s['attachment_path'] ?? '');
          if ($legacyPath !== '') $shownPaths[$legacyPath] = ['legacy'=>true,'id'=>(int)$s['submission_id'],'name'=>(string)($s['attachment_name'] ?: basename($legacyPath))];
          foreach (($filesBySubmission[(int)($s['submission_id'] ?? 0)] ?? []) as $att) {
              $path=(string)$att['file_path'];
              $shownPaths[$path]=['legacy'=>false,'id'=>(int)$att['id'],'name'=>(string)$att['file_name']];
          }
        ?>
        <?php if ($shownPaths): ?>
          <div style="margin-top:14px">
            <h4>Файли роботи</h4>
            <div class="actions" style="flex-wrap:wrap">
              <?php foreach ($shownPaths as $path=>$file):
                $fileUrl = $file['legacy'] ? 'free-submission-file/'.$file['id'] : 'free-submission-attachment/'.$file['id'];
                $previewUrl = $file['legacy'] ? 'free-submission-preview-single/'.$file['id'] : 'free-submission-preview/'.$file['id'];
                $previewable = in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), ['pdf','png','jpg','jpeg','gif','webp','txt','md','csv','json','xml','py','c','h','cpp','hpp','java','js','ts','css'], true);
              ?>
                <?php if ($previewable): ?><a class="btn ghost" href="<?=url($previewUrl)?>" target="_blank" rel="noopener">👁 Переглянути</a><?php endif; ?>
                <a class="btn ghost" href="<?=url($fileUrl)?>">⬇ Завантажити: <?=e($file['name'])?></a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if (!empty($s['submission_id'])): ?>
          <form method="post" class="form" style="margin-top:16px;padding-top:14px;border-top:1px solid var(--line)">
            <input type="hidden" name="csrf" value="<?=csrf()?>">
            <input type="hidden" name="assignment_id" value="<?=$s['assignment_id']?>">
            <input type="hidden" name="student_id" value="<?=$s['student_id']?>">
            <label>Оцінка (0–100)
              <input type="number" name="grade" min="0" max="100" step="0.5" value="<?=e($s['grade'] ?? '')?>" placeholder="Не оцінено">
            </label>
            <label>Коментар учню
              <textarea name="teacher_feedback" rows="3" placeholder="Напишіть, що вдалося добре і що потрібно виправити"><?=e($s['teacher_feedback'] ?? '')?></textarea>
            </label>
            <button class="btn primary" type="submit">💾 Зберегти оцінку та коментар</button>
          </form>
        <?php elseif (!empty($s['workspace_id']) && ($s['answer_mode'] ?? '') === 'code'): ?>
          <p class="muted">Оцінювання стане доступним після того, як учень надішле роботу на перевірку.</p>
        <?php endif; ?>

      <?php else: ?>
        <?php if ($attempts): ?>
          <h4>Спроби учня</h4>
          <div class="table-wrap"><table>
            <thead><tr><th>Дата</th><th>Правильні / виконано</th><th>Відсоток</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($attempts as $attempt): $attemptTotal=(int)($attempt['answer_count']??$attempt['total']??0); $attemptCorrect=(int)($attempt['correct_count']??$attempt['score']??0); $percent=$attemptTotal>0?round($attemptCorrect/$attemptTotal*100):0; $displayAttemptType=(string)($attempt['display_type']??$attempt['type']??''); $viewMode=in_array($displayAttemptType,['memory','flashcards'],true); $metricLabel=$viewMode?'Переглянуто':($displayAttemptType==='pairs'?'Знайдено пар':'Правильно'); ?>
                <tr>
                  <td><?=e($attempt['created_at'] ?? '—')?></td>
                  <td><b><?=$metricLabel?>: <?=$attemptCorrect?> / <?=$attemptTotal?></b></td>
                  <td><?=e($percent)?>%</td>
                  <td><a class="btn ghost small" href="<?=url('analytics-attempt/'.$courseId.'/'.$s['student_id'].'/'.$attempt['id'])?>">Переглянути відповіді →</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table></div>
          <p class="muted">Для тестів показано кількість правильних відповідей, для гри «Знайди пари» — знайдені пари, для карток — переглянуті елементи. Натисніть «Переглянути відповіді», щоб побачити деталі.</p>
        <?php elseif (($s['content_type'] ?? '') === 'roulette'): ?>
          <div class="notice">Цей тип завдання зараз відкриває рулетку, але не записує окрему спробу або відповідь у журнал. Тому оцінити його автоматично тут неможливо.</div>
        <?php else: ?>
          <p class="muted">Учень ще не виконав завдання або система ще не отримала його спробу.</p>
        <?php endif; ?>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
  <?php if ($lastAssignment !== 0): ?></div></section><?php endif; ?>
<?php endif; ?>

<script src="<?=e(base_url().'/public/js/python-browser-runner.js?v=5')?>"></script>
<script>
(() => {
  const runUrl = <?=json_encode(url('code-run'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)?>;
  const csrfToken = <?=json_encode(csrf(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)?>;
  const saveBlob = (content, filename, mime = 'text/plain;charset=utf-8') => {
    const blob = new Blob([content], {type: mime});
    const objectUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = filename;
    document.body.append(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(objectUrl);
  };
  document.querySelectorAll('.download-student-code').forEach((button) => {
    button.addEventListener('click', () => {
      const card = button.closest('.card');
      const source = card?.querySelector('.student-code-source');
      const language = card?.querySelector('.student-code-language')?.value || 'python';
      if (!source) return;
      const extension = ({python:'py', javascript:'js', c:'c', cpp:'cpp', java:'java', html:'html'})[language] || 'txt';
      saveBlob(source.value, 'student-work-' + Date.now() + '.' + extension, language === 'html' ? 'text/html;charset=utf-8' : 'text/plain;charset=utf-8');
    });
  });
  document.querySelectorAll('.download-student-answer').forEach((button) => {
    button.addEventListener('click', () => {
      const card = button.closest('.card');
      const answer = card?.querySelector('.free-task-instructions');
      if (answer) saveBlob(answer.innerText || answer.textContent || '', 'student-answer-' + Date.now() + '.txt');
    });
  });
  document.querySelectorAll('.run-student-code').forEach((button) => {
    button.addEventListener('click', async () => {
      const card = button.closest('.card');
      const source = card?.querySelector('.student-code-source');
      const language = card?.querySelector('.student-code-language');
      const output = card?.querySelector('.student-code-output');
      const plots = card?.querySelector('.student-code-plots');
      const stdin = card?.querySelector('.student-code-stdin');
      const preview = card?.querySelector('.student-code-preview');
      const frame = preview?.querySelector('iframe');
      if (!source || !language || !output) return;
      if (language.value === 'html') {
        if (preview && frame) {
          preview.hidden = false;
          frame.srcdoc = source.value;
          output.textContent = 'HTML-проект відкрито в ізольованому перегляді.';
        }
        return;
      }
      if (preview) preview.hidden = true;
      button.disabled = true;
      output.textContent = 'Запуск…';
      if (plots) plots.replaceChildren();
      try {
        let rendered = '';
        if (language.value === 'python' && window.QuizSpacePythonRunner?.needsBrowserRuntime(source.value)) {
          const result = await window.QuizSpacePythonRunner.run(source.value, stdin?.value || '');
          rendered = ['[Python · браузерне середовище]', result.stdout || '', result.stderr ? '[stderr]\n' + result.stderr : '', 'Код завершення: ' + result.code].filter(Boolean).join('\n');
          (result.plots || []).forEach((base64, index) => {
            const figure = document.createElement('figure');
            figure.className = 'code-lab-plot';
            const image = document.createElement('img');
            image.src = 'data:image/png;base64,' + base64;
            image.alt = 'Графік ' + (index + 1);
            figure.append(image);
            const caption = document.createElement('figcaption');
            caption.textContent = 'Графік ' + (index + 1);
            figure.append(caption);
            plots?.append(figure);
          });
        } else {
          const response = await fetch(runUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'X-QuizSpace-CSRF': csrfToken},
            body: JSON.stringify({language: language.value, source: source.value, stdin: stdin?.value || ''})
          });
          const raw = await response.text();
          let data = {};
          try { data = JSON.parse(raw); } catch (_) {}
          if (!response.ok) throw new Error(data.error || ('HTTP ' + response.status));
          const run = data.run || {};
          rendered = [data.compile?.output ? '[Компиляція]\n' + data.compile.output : '', run.stdout || '', run.stderr ? '[stderr]\n' + run.stderr : '', 'Код завершення: ' + (run.code ?? 0)].filter(Boolean).join('\n');
        }
        output.textContent = rendered || 'Виконано без виводу.';
      } catch (error) {
        output.textContent = 'Не вдалося запустити: ' + (error?.message || String(error));
      } finally {
        button.disabled = false;
      }
    });
  });
})();
</script>
