<?php $isProgramming=($task['assignment_kind']??(($task['answer_mode']??'text')==='code'?'programming':'free'))==='programming'; $selectedCodeLanguage=(string)($submission['code_language']??$task['code_language']??'python'); $codeLanguages=['python'=>'Python 3','c'=>'C','cpp'=>'C++','java'=>'Java','javascript'=>'JavaScript (Node.js)','html'=>'HTML game (browser)']; if(!isset($codeLanguages[$selectedCodeLanguage]))$selectedCodeLanguage='python'; ?>
<div class="student-assignment-page">
<div class="page-head"><div><span class="eyebrow"><?=$isProgramming?'CODE LAB · ПРОГРАММУВАННЯ':'ВІЛЬНЕ ЗАВДАННЯ'?></span><h1><?=e($task['title'])?></h1><?php if(!empty($task['due_at'])): ?><p class="muted">Дедлайн: <?=e($task['due_at'])?></p><?php endif; ?></div></div>
<section class="card student-assignment-condition"><h2>Умова завдання</h2><div class="free-task-instructions"><?=nl2br(e($task['instructions']))?></div></section>
<form method="post" enctype="multipart/form-data" class="card form code-assignment-form student-assignment-form" id="studentAssignmentForm">
<input type="hidden" name="csrf" value="<?=csrf()?>">
<section class="student-assignment-panel student-assignment-work">
<?php if(($task['answer_mode']??'text')==='code'): ?>
<div class="section-title"><div><h2>Робоче середовище Code Lab</h2><p class="muted">Редактор, запуск коду, консоль введення/виведення, HTML-перегляд і побудова графіків. Чернетка зберігається під час роботи.</p></div><span class="pill" id="code-draft-status"><?=!empty($submission['submitted_at'])?'Попередню версію вже надіслано':(!empty($submission['workspace_status'])&&$submission['workspace_status']==='draft'?'Чернетка збережена':'Чернетка ще не надіслана')?></span></div>
<div class="code-lab code-assignment-lab">
 <div class="code-lab-toolbar">
  <label for="code-language">Мова</label>
  <select id="code-language" name="code_language" aria-label="Мова програмування"><?php foreach($codeLanguages as $key=>$label): ?><option value="<?=e($key)?>" <?=$selectedCodeLanguage===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select>
  <button class="btn primary" id="code-run" type="button">▶ Запустить</button>
  <button class="btn ghost" id="code-preview-game" type="button" hidden>▶ Открыть игру</button>
  <button class="btn ghost" id="code-game-template" type="button">🎮 Шаблон игры</button>
  <button class="btn ghost" id="code-download" type="button">⬇ Скачать файл</button>
  <button class="btn ghost" id="code-reset" type="button">Вернуть пример</button>
  <button class="btn ghost" id="code-clear" type="button">Очистить вывод</button>
  <button class="btn ghost" id="code-save-draft" type="button">💾 Сохранить черновик</button>
 </div>
 <textarea id="code-source" name="answer_text" class="code-lab-editor" data-draft-key="assignment-<?=$task['id']?>" spellcheck="false" aria-label="Исходный код"><?=e($submission['answer_text']??($task['starter_code']??''))?></textarea>
 <div class="code-lab-source-meta"><span id="code-editor-status">Редактор загружается…</span><span>Ctrl + Enter — запуск</span></div>
 <section class="code-lab-console" aria-label="Консоль программы">
  <div class="code-lab-console-head"><b>КОНСОЛЬ ВВОДА / ВЫВОДА</b><div class="code-console-actions"><button class="btn ghost" id="code-console-finish" type="button" hidden>Завершить ввод</button><button class="btn ghost" id="code-console-clear-input" type="button">Очистить ввод</button></div></div>
  <pre id="code-output" class="code-lab-output">Код готов к запуску.</pre>
  <div id="code-console-history" class="code-console-history" aria-live="polite"></div>
  <div id="code-console-form" class="code-console-input-row" role="group" aria-label="Ввод данных в программу">
   <span aria-hidden="true">›</span><input id="code-console-input" type="text" autocomplete="off" placeholder="Введите данные для программы…" aria-label="Ввод в консоль">
   <button class="btn primary" id="code-console-send" type="button">↵ Ввод</button>
  </div>
  <p id="code-console-status" class="code-lab-note">Сначала нажмите «Запустить». Когда программа запросит данные, введите их здесь и нажмите Enter или «Ввод».</p>
  <textarea id="code-stdin" name="code_stdin" hidden aria-hidden="true"><?=e($submission['code_stdin']??'')?></textarea>
 </section>
 <div class="code-lab-result"><div id="code-plots" class="code-lab-plots" aria-live="polite"></div><div id="code-game-preview" class="code-game-preview" hidden><div class="code-game-preview-head"><b>Предпросмотр игры</b><button class="btn ghost" id="code-game-reload" type="button">↻ Перезапустить</button></div><iframe id="code-game-frame" title="Безопасный предпросмотр HTML-игры" sandbox="allow-scripts allow-pointer-lock allow-modals allow-forms allow-downloads" referrerpolicy="no-referrer"></iframe></div></div>
 <section class="code-array-tool" aria-label="Построение графика из массива">
  <div class="code-array-heading"><div><b>Массив → график</b><p>Постройте линейный или столбчатый график по числам, которые программа вывела в консоль, или вставьте массив вручную.</p></div></div>
  <div class="code-array-tabs" role="tablist" aria-label="Режим визуализации">
   <button type="button" class="code-array-tab is-active" id="code-array-tab-data" data-array-tab="data" role="tab" aria-selected="true" aria-controls="code-array-panel-data">Массив</button>
   <button type="button" class="code-array-tab" id="code-array-tab-chart" data-array-tab="chart" role="tab" aria-selected="false" aria-controls="code-array-panel-chart" disabled>График из массива</button>
  </div>
  <div class="code-array-panel" id="code-array-panel-data" data-array-panel="data" role="tabpanel" aria-labelledby="code-array-tab-data">
   <label for="code-array-input">Значения массива</label>
   <textarea id="code-array-input" rows="3" spellcheck="false" placeholder="Например: [2, 4, 6, 8, 10]"></textarea>
   <div class="code-array-controls"><label for="code-array-type">Тип графика</label><select id="code-array-type"><option value="line">Линейный</option><option value="bar">Столбчатый</option></select><button type="button" class="btn ghost" id="code-array-from-output">Взять массив из консоли</button><button type="button" class="btn primary" id="code-array-build">Построить график</button></div>
   <p class="code-array-status" id="code-array-status" role="status">Можно вставить массив вручную или забрать его из вывода программы.</p>
  </div>
  <div class="code-array-panel" id="code-array-panel-chart" data-array-panel="chart" role="tabpanel" aria-labelledby="code-array-tab-chart" hidden><div id="code-array-chart" class="code-array-chart" aria-live="polite"></div><button type="button" class="btn ghost" data-array-tab="data">← Изменить массив</button></div>
 </section>
 <p class="code-lab-note">Python с научными библиотеками и Matplotlib выполняется в браузерном Python runtime; HTML отображается в изолированном предпросмотре. C, C++, Java и JavaScript используют настроенный серверный исполнитель или резервный runner. В пакетном runner при вводе программа повторно запускается с накопленными строками stdin.</p>
</div>
<?php else: ?>
<label for="answer_text">Текстова відповідь</label><textarea id="answer_text" name="answer_text" rows="8" placeholder="Напишіть відповідь тут..." required><?=e($submission['answer_text']??'')?></textarea>
<?php endif; ?>
</section>
<section class="student-assignment-panel student-assignment-attachments">
<div><h3>Файлы к работе</h3><p class="muted">Можно прикрепить несколько файлов, например исходный код, документ, архив или изображение. Максимум 50 МБ на файл.</p></div>
<label for="attachments">Прикрепить файлы (необязательно)</label>
<input id="attachments" name="attachments[]" type="file" multiple accept=".txt,.md,.pdf,.doc,.docx,.odt,.png,.jpg,.jpeg,.gif,.webp,.py,.c,.h,.cpp,.hpp,.java,.js,.ts,.html,.css,.json,.xml,.csv,.xlsx,.zip,.mp4,.webm,.mov,.m4v">
<?php if(!empty($attachments)): ?><div class="muted"><b>Раніше прикріплені файли:</b><ul><?php foreach($attachments as $att): ?><li><a href="<?=url('free-submission-attachment/'.$att['id'])?>">⬇ <?=e($att['file_name'])?></a></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if(!empty($submission['attachment_name'])): ?><p class="muted"><a href="<?=url('free-submission-file/'.$submission['id'])?>">Ранее прикреплён файл: <?=e($submission['attachment_name'])?></a></p><?php endif; ?>
</section>
<section class="student-assignment-panel student-assignment-feedback">
<?php if(!empty($submission['submitted_at'])): ?><p class="notice">Остання відправлена версія: <?=e($submission['submitted_at'])?></p><?php endif; ?>
<?php if(isset($submission['grade']) && $submission['grade']!==null): ?><div class="notice"><h3>Оцінка викладача: <?=e($submission['grade'])?> / 100</h3><?php if(!empty($submission['teacher_feedback'])): ?><p><?=nl2br(e($submission['teacher_feedback']))?></p><?php endif; ?></div><?php elseif(!empty($submission['teacher_feedback'])): ?><div class="notice"><h3>Коментар викладача</h3><p><?=nl2br(e($submission['teacher_feedback']))?></p></div><?php endif; ?>
</section>
<button class="btn primary student-assignment-submit" type="submit"><?=$isProgramming?'Надіслати програму викладачу':'Отправить вольную работу'?></button>
</form>
</div>
<?php if(($task['answer_mode']??'text')==='code'): ?>
<script>window.QUIZSPACE_CODE_RUN_URL=<?=json_encode(url('code-run'))?>;window.QUIZSPACE_CSRF=<?=json_encode(csrf())?>;window.QUIZSPACE_CODE_DRAFT_SAVE_URL=<?=json_encode(url('code-task-save/'.$task['id']))?>;</script>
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
<?php endif; ?>
