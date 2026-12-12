<?php
$statusLabels=['draft'=>'Черновик','submitted'=>'Отправлен учителю на проверку','revision_requested'=>'Учитель просит доработать','accepted'=>'Проект принят'];
$statusClasses=['draft'=>'is-draft','submitted'=>'is-submitted','revision_requested'=>'is-revision','accepted'=>'is-accepted'];
$status=$project['review_status']??'draft';
$projectLanguages=['python'=>'Python 3','c'=>'C','cpp'=>'C++','java'=>'Java','javascript'=>'JavaScript (Node.js)','html'=>'HTML game (browser)'];
$projectLanguage=(string)($project['language']??'python');if(!isset($projectLanguages[$projectLanguage]))$projectLanguage='python';
?>
<div class="page-head">
  <div><span class="eyebrow">CODE LAB · МОЙ ПРОЕКТ</span><h1><?=e($project['title'])?></h1><p class="muted">Полноценное рабочее окно Code Lab. Выберите преподавателя, которому хотите предоставить доступ к проекту, и отправьте ему работу на проверку.</p></div>
  <a class="btn ghost" href="<?=url('student-projects')?>">← Мои программные проекты</a>
</div>
<div class="student-project-review-state">
  <span class="project-status <?=e($statusClasses[$status]??'is-draft')?>"><?=e($statusLabels[$status]??'Черновик')?></span>
  <?php if(!empty($project['submitted_at'])): ?><span class="muted">Отправлен: <?=e($project['submitted_at'])?></span><?php endif; ?>
  <?php if(!empty($project['reviewed_at'])): ?><span class="muted">Проверен: <?=e($project['reviewed_at'])?></span><?php endif; ?>
</div>
<?php if(!empty($project['teacher_feedback'])): ?><div class="notice student-project-feedback"><b>Комментарий учителя</b><p><?=nl2br(e($project['teacher_feedback']))?></p></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card form student-project-form student-project-editor student-project-codelab" id="studentProjectCodeForm">
  <input type="hidden" name="csrf" value="<?=csrf()?>">
  <label>Название проекта<input name="title" required maxlength="180" value="<?=e($project['title'])?>"></label>
  <div class="code-lab code-project-lab">
    <div class="code-lab-toolbar">
      <label for="code-language">Язык</label>
      <select name="language" id="code-language" aria-label="Язык программирования"><?php foreach($projectLanguages as $key=>$label): ?><option value="<?=e($key)?>" <?=$projectLanguage===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select>
      <button class="btn primary" id="code-run" type="button">▶ Запустить</button>
      <button class="btn ghost" id="code-preview-game" type="button" hidden>▶ Открыть игру</button>
      <button class="btn ghost" id="code-game-template" type="button">🎮 Шаблон игры</button>
      <button class="btn ghost" id="code-download" type="button">⬇ Скачать файл</button>
      <button class="btn ghost" id="code-reset" type="button">Вернуть пример</button>
      <button class="btn ghost" id="code-clear" type="button">Очистить вывод</button>
    </div>
    <textarea id="code-source" name="source_code" class="code-lab-editor" data-draft-key="student-project-<?=$project['id']?>" spellcheck="false" aria-label="Исходный код проекта"><?=e($project['source_code'])?></textarea>
    <div class="code-lab-source-meta"><span id="code-editor-status">Редактор загружается…</span><span>Ctrl + Enter — запуск</span></div>
    <section class="code-lab-console" aria-label="Консоль программы">
      <div class="code-lab-console-head"><b>КОНСОЛЬ ВВОДА / ВЫВОДА</b><div class="code-console-actions"><button class="btn ghost" id="code-console-finish" type="button" hidden>Завершить ввод</button><button class="btn ghost" id="code-console-clear-input" type="button">Очистить ввод</button></div></div>
      <pre id="code-output" class="code-lab-output">Код готов к запуску.</pre>
      <div id="code-console-history" class="code-console-history" aria-live="polite"></div>
      <div id="code-console-form" class="code-console-input-row" role="group" aria-label="Ввод данных в программу"><span aria-hidden="true">›</span><input id="code-console-input" type="text" autocomplete="off" placeholder="Введите данные для программы…" aria-label="Ввод в консоль"><button class="btn primary" id="code-console-send" type="button">↵ Ввод</button></div>
      <p id="code-console-status" class="code-lab-note">Нажмите «Запустить», затем вводите данные в поле консоли. Поддерживаются Python input(), C/C++ stdin, Java Scanner и JavaScript process.stdin.</p>
      <textarea id="code-stdin" name="stdin_data" hidden aria-hidden="true"><?=e($project['stdin_data']??'')?></textarea>
    </section>
    <div class="code-lab-result"><div id="code-plots" class="code-lab-plots" aria-live="polite"></div><div id="code-game-preview" class="code-game-preview" hidden><div class="code-game-preview-head"><b>Предпросмотр игры</b><button class="btn ghost" id="code-game-reload" type="button">↻ Перезапустить</button></div><iframe id="code-game-frame" title="Безопасный предпросмотр HTML-игры" sandbox="allow-scripts allow-pointer-lock allow-modals allow-forms allow-downloads" referrerpolicy="no-referrer"></iframe></div></div>
    <section class="code-array-tool" aria-label="Построение графика из массива">
      <div class="code-array-heading"><div><b>Массив → график</b><p>Можно построить график по массиву, выведенному программой, или по значениям, введённым вручную.</p></div></div>
      <div class="code-array-tabs" role="tablist" aria-label="Режим визуализации"><button type="button" class="code-array-tab is-active" id="code-array-tab-data" data-array-tab="data" role="tab" aria-selected="true" aria-controls="code-array-panel-data">Массив</button><button type="button" class="code-array-tab" id="code-array-tab-chart" data-array-tab="chart" role="tab" aria-selected="false" aria-controls="code-array-panel-chart" disabled>График из массива</button></div>
      <div class="code-array-panel" id="code-array-panel-data" data-array-panel="data" role="tabpanel" aria-labelledby="code-array-tab-data"><label for="code-array-input">Значения массива</label><textarea id="code-array-input" rows="3" spellcheck="false" placeholder="Например: [2, 4, 6, 8, 10]"></textarea><div class="code-array-controls"><label for="code-array-type">Тип графика</label><select id="code-array-type"><option value="line">Линейный</option><option value="bar">Столбчатый</option></select><button type="button" class="btn ghost" id="code-array-from-output">Взять массив из консоли</button><button type="button" class="btn primary" id="code-array-build">Построить график</button></div><p class="code-array-status" id="code-array-status" role="status">Можно вставить массив вручную или забрать его из вывода программы.</p></div>
      <div class="code-array-panel" id="code-array-panel-chart" data-array-panel="chart" role="tabpanel" aria-labelledby="code-array-tab-chart" hidden><div id="code-array-chart" class="code-array-chart" aria-live="polite"></div><button type="button" class="btn ghost" data-array-tab="data">← Изменить массив</button></div>
    </section>
    <p class="code-lab-note">HTML-игры запускаются в изолированном предпросмотре. Python с NumPy/Matplotlib строит графики в браузере. Остальные языки используют настроенный серверный runner или резервный runner.</p>
  </div>

  <section class="student-project-share-panel">
    <h2>Предоставить доступ преподавателю</h2>
    <label>Преподаватель для проверки
      <select name="teacher_id"><option value="">Не выбран</option><?php foreach($teachers as $teacher): ?><option value="<?=$teacher['id']?>" <?=((int)($project['shared_teacher_id']??0)===(int)$teacher['id'])?'selected':''?>><?=e($teacher['name'])?> · <?=e($teacher['email'])?></option><?php endforeach; ?></select>
    </label>
    <small class="muted">Доступны преподаватели ваших активных курсов. Чтобы преподаватель увидел проект, выберите его и нажмите «Отправить на проверку».</small>
  </section>
  <label>Добавить файлы проекта<input type="file" name="attachments[]" multiple accept=".txt,.md,.pdf,.doc,.docx,.odt,.png,.jpg,.jpeg,.gif,.webp,.py,.c,.h,.cpp,.hpp,.java,.js,.ts,.html,.css,.json,.xml,.csv,.xlsx,.zip"></label>
  <?php if($projectFiles): ?><div class="student-project-files"><b>Прикреплённые файлы</b><ul><?php foreach($projectFiles as $file): ?><li><a href="<?=url('student-project-file/'.$file['id'])?>">⬇ <?=e($file['file_name'])?></a></li><?php endforeach; ?></ul></div><?php endif; ?>
  <div class="student-project-actions">
    <button class="btn ghost" type="submit" name="project_action" value="save">💾 Сохранить проект</button>
    <button class="btn primary" type="submit" name="project_action" value="submit_review">Отправить преподавателю на проверку →</button>
  </div>
</form>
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
