<?php
$statusLabels=['draft'=>'Черновик','submitted'=>'Ожидает проверки','revision_requested'=>'Возвращён на доработку','accepted'=>'Принят'];
$statusClasses=['draft'=>'is-draft','submitted'=>'is-submitted','revision_requested'=>'is-revision','accepted'=>'is-accepted'];
$status=$project['review_status']??'draft';
$projectLanguages=['python'=>'Python 3','c'=>'C','cpp'=>'C++','java'=>'Java','javascript'=>'JavaScript (Node.js)','html'=>'HTML game (browser)'];
$projectLanguage=(string)($project['language']??'python');
if(!isset($projectLanguages[$projectLanguage]))$projectLanguage='python';
?>
<div class="page-head">
  <div><span class="eyebrow">CODE LAB · ПРОВЕРКА ПРОЕКТА</span><h1><?=e($project['title'])?></h1><p class="muted">Автор: <?=e($project['student_name'])?> (<?=e($project['student_email'])?>) · <?=e(strtoupper($projectLanguage))?></p></div>
  <a class="btn ghost" href="<?=url('teacher-projects')?>">← Проекты учеников</a>
</div>
<div class="student-project-review-state">
  <span class="project-status <?=e($statusClasses[$status]??'is-draft')?>"><?=e($statusLabels[$status]??'Черновик')?></span>
  <?php if(!empty($project['submitted_at'])): ?><span class="muted">Отправлен: <?=e($project['submitted_at'])?></span><?php endif; ?>
  <?php if(!empty($project['reviewed_at'])): ?><span class="muted">Проверен: <?=e($project['reviewed_at'])?></span><?php endif; ?>
</div>
<?php if(!empty($project['teacher_feedback'])): ?><div class="notice"><b>Предыдущий комментарий</b><p><?=nl2br(e($project['teacher_feedback']))?></p></div><?php endif; ?>

<section class="card teacher-project-code teacher-project-codelab">
  <div class="section-title"><div><h2>Рабочее пространство проекта</h2><p class="muted">Просмотрите код, запустите программу, проверьте ввод/вывод, HTML-предпросмотр и графики.</p></div></div>
  <div class="code-lab code-project-lab">
    <div class="code-lab-toolbar">
      <label for="code-language">Язык</label>
      <select id="code-language" aria-label="Язык программирования" disabled>
        <option value="<?=e($projectLanguage)?>" selected><?=e($projectLanguages[$projectLanguage])?></option>
      </select>
      <button class="btn primary" id="code-run" type="button">▶ Запустить</button>
      <button class="btn ghost" id="code-preview-game" type="button" hidden>▶ Открыть игру</button>
      <button class="btn ghost" id="code-download" type="button">⬇ Скачать файл</button>
      <button class="btn ghost" id="code-clear" type="button">Очистить вывод</button>
    </div>
    <textarea id="code-source" class="code-lab-editor" data-draft-key="teacher-project-<?=$project['id']?>" spellcheck="false" readonly aria-label="Исходный код ученика"><?=e($project['source_code'])?></textarea>
    <div class="code-lab-source-meta"><span id="code-editor-status">Редактор загружается…</span><span>Режим просмотра · исходный код ученика не изменяется</span></div>
    <section class="code-lab-console" aria-label="Консоль программы">
      <div class="code-lab-console-head"><b>КОНСОЛЬ ВВОДА / ВЫВОДА</b><div class="code-console-actions"><button class="btn ghost" id="code-console-finish" type="button" hidden>Завершить ввод</button><button class="btn ghost" id="code-console-clear-input" type="button">Очистить ввод</button></div></div>
      <pre id="code-output" class="code-lab-output">Код готов к запуску.</pre>
      <div id="code-console-history" class="code-console-history" aria-live="polite"></div>
      <div id="code-console-form" class="code-console-input-row" role="group" aria-label="Ввод данных в программу">
        <span aria-hidden="true">›</span>
        <input id="code-console-input" type="text" autocomplete="off" placeholder="Введите данные для программы…" aria-label="Ввод в консоль">
        <button class="btn primary" id="code-console-send" type="button">↵ Ввод</button>
      </div>
      <p id="code-console-status" class="code-lab-note">Введите данные, которые запрашивает программа. Консоль не меняет исходный код ученика.</p>
      <textarea id="code-stdin" hidden aria-hidden="true"><?=e($project['stdin_data']??'')?></textarea>
    </section>
    <div class="code-lab-result">
      <div id="code-plots" class="code-lab-plots" aria-live="polite"></div>
      <div id="code-game-preview" class="code-game-preview" hidden>
        <div class="code-game-preview-head"><b>Предпросмотр игры</b><button class="btn ghost" id="code-game-reload" type="button">↻ Перезапустить</button></div>
        <iframe id="code-game-frame" title="Безопасный предпросмотр HTML-проекта" sandbox="allow-scripts allow-pointer-lock allow-modals allow-forms allow-downloads" referrerpolicy="no-referrer"></iframe>
      </div>
    </div>
    <section class="code-array-tool" aria-label="Построение графика из массива">
      <div class="code-array-heading"><div><b>Массив → график</b><p>Постройте график по массиву, который программа вывела в консоль, или введите значения вручную.</p></div></div>
      <div class="code-array-tabs" role="tablist" aria-label="Режим визуализации">
        <button type="button" class="code-array-tab is-active" id="code-array-tab-data" data-array-tab="data" role="tab" aria-selected="true" aria-controls="code-array-panel-data">Массив</button>
        <button type="button" class="code-array-tab" id="code-array-tab-chart" data-array-tab="chart" role="tab" aria-selected="false" aria-controls="code-array-panel-chart" disabled>График из массива</button>
      </div>
      <div class="code-array-panel" id="code-array-panel-data" data-array-panel="data" role="tabpanel" aria-labelledby="code-array-tab-data">
        <label for="code-array-input">Значения массива</label>
        <textarea id="code-array-input" rows="3" spellcheck="false" placeholder="Например: [2, 4, 6, 8, 10]"></textarea>
        <div class="code-array-controls">
          <label for="code-array-type">Тип графика</label>
          <select id="code-array-type"><option value="line">Линейный</option><option value="bar">Столбчатый</option></select>
          <button type="button" class="btn ghost" id="code-array-from-output">Взять массив из консоли</button>
          <button type="button" class="btn primary" id="code-array-build">Построить график</button>
        </div>
        <p class="code-array-status" id="code-array-status" role="status">Можно вставить массив вручную или забрать его из вывода программы.</p>
      </div>
      <div class="code-array-panel" id="code-array-panel-chart" data-array-panel="chart" role="tabpanel" aria-labelledby="code-array-tab-chart" hidden>
        <div id="code-array-chart" class="code-array-chart" aria-live="polite"></div>
        <button type="button" class="btn ghost" data-array-tab="data">← Изменить массив</button>
      </div>
    </section>
    <p class="code-lab-note">HTML выполняется в изолированном предпросмотре. Python с NumPy/Matplotlib использует браузерный Pyodide. Для C, C++, Java и JavaScript нужен настроенный удалённый или резервный runner.</p>
  </div>
</section>

<?php if($projectFiles): ?><section class="card student-project-files"><h2>Файлы проекта</h2><ul><?php foreach($projectFiles as $file): ?><li><a href="<?=url('student-project-file/'.$file['id'])?>">⬇ <?=e($file['file_name'])?></a></li><?php endforeach; ?></ul></section><?php endif; ?>

<section class="card form teacher-project-review-form">
  <h2>Результат проверки</h2>
  <form method="post" class="form">
    <input type="hidden" name="csrf" value="<?=csrf()?>">
    <label>Комментарий ученику<textarea name="teacher_feedback" rows="4" placeholder="Напишите, что получилось или что нужно исправить."><?=e($project['teacher_feedback']??'')?></textarea></label>
    <div class="student-project-actions">
      <button class="btn primary" name="review_status" value="accepted" type="submit">✓ Принять проект</button>
      <button class="btn ghost" name="review_status" value="revision_requested" type="submit">↩ Вернуть на доработку</button>
    </div>
  </form>
</section>

<script>window.QUIZSPACE_CODE_RUN_URL=<?=json_encode(url('code-run'))?>;window.QUIZSPACE_CSRF=<?=json_encode(csrf())?>;</script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/codemirror.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/theme/material-darker.min.css">
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/codemirror.min.js"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/xml/xml.min.js"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/css/css.min.js"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/htmlmixed/htmlmixed.min.js"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/python/python.min.js"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/clike/clike.min.js"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/javascript/javascript.min.js"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/addon/edit/closebrackets.min.js"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/addon/edit/matchbrackets.min.js"></script>
<script defer src="<?=e(base_url().'/public/js/python-browser-runner.js?v=4')?>"></script>
<script defer src="<?=e(base_url().'/public/js/code-lab.js?v=28')?>"></script>
