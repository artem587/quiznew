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
<div class="page-head">
 <div><span class="eyebrow">DEVELOPER TOOLS</span><h1>Code Lab</h1><p class="muted">Редактор и запуск Python, C, C++, Java и JavaScript. Создавайте HTML-игры, смотрите предпросмотр и скачивайте готовые файлы.</p></div>
</div>
<div class="card code-lab">
 <div class="code-lab-toolbar">
  <label for="code-language">Язык</label>
  <select id="code-language">
   <option value="python">Python 3</option><option value="c">C</option><option value="cpp">C++</option><option value="java">Java</option><option value="javascript">JavaScript (Node.js)</option><option value="html">HTML game (browser)</option>
  </select>
  <button class="btn primary" id="code-run" type="button">▶ Запустить</button>
  <button class="btn ghost" id="code-preview-game" type="button" hidden>▶ Открыть игру</button>
  <button class="btn ghost" id="code-game-template" type="button">🎮 Шаблон игры</button>
  <button class="btn ghost" id="code-download" type="button">⬇ Скачать файл</button>
  <button class="btn ghost" id="code-reset" type="button">Вернуть пример</button>
  <button class="btn ghost" id="code-clear" type="button">Очистить вывод</button>
 </div>
 <textarea id="code-source" class="code-lab-editor" spellcheck="false" aria-label="Исходный код">import math

values = [round(math.sin(x / 10), 4) for x in range(0, 63, 5)]
print("Массив:", values)
print("Сумма:", sum(values))</textarea>
 <div class="code-lab-source-meta"><span id="code-editor-status">Редактор загружается…</span><span>Ctrl + Enter — запуск</span></div>
 <section class="code-lab-console" aria-label="Консоль программы">
  <div class="code-lab-console-head"><b>КОНСОЛЬ</b><div class="code-console-actions"><button class="btn ghost" id="code-console-finish" type="button" hidden>Завершить ввод</button><button class="btn ghost" id="code-console-clear-input" type="button">Очистить ввод</button></div></div>
  <pre id="code-output" class="code-lab-output">Код готовий до запуску.</pre>
  <div id="code-console-history" class="code-console-history" aria-live="polite"></div>
  <div id="code-console-form" class="code-console-input-row" role="group" aria-label="Ввод данных в программу">
   <span aria-hidden="true">›</span><input id="code-console-input" type="text" autocomplete="off" placeholder="Введите строку для программы…" aria-label="Ввод в консоль">
   <button class="btn primary" id="code-console-send" type="button">↵ Ввод</button>
  </div>
  <p id="code-console-status" class="code-lab-note">Python с input() запрашивает ввод здесь. Для C, C++, Java и JavaScript ответы передаются через stdin; серверный исполнитель запускает сценарий заново с накопленными строками при каждом новом ответе.</p>
  <textarea id="code-stdin" hidden aria-hidden="true"></textarea>
 </section>
 <div class="code-lab-result"><div id="code-plots" class="code-lab-plots" aria-live="polite"></div><div id="code-game-preview" class="code-game-preview" hidden><div class="code-game-preview-head"><b>Предпросмотр игры</b><button class="btn ghost" id="code-game-reload" type="button">↻ Перезапустить</button></div><iframe id="code-game-frame" title="Безопасный предпросмотр HTML-игры" sandbox="allow-scripts allow-pointer-lock allow-modals allow-forms allow-downloads" referrerpolicy="no-referrer"></iframe></div></div>
 <section class="code-array-tool" aria-label="Построение графика из массива">
  <div class="code-array-heading"><div><b>Массив → график</b><p>Работает с числами из Python, NumPy, C, C++, Java и JavaScript — без дополнительных библиотек.</p></div></div>
  <div class="code-array-tabs" role="tablist" aria-label="Режим визуализации">
   <button type="button" class="code-array-tab is-active" id="code-array-tab-data" data-array-tab="data" role="tab" aria-selected="true" aria-controls="code-array-panel-data">Массив</button>
   <button type="button" class="code-array-tab" id="code-array-tab-chart" data-array-tab="chart" role="tab" aria-selected="false" aria-controls="code-array-panel-chart" disabled>График из массива</button>
  </div>
  <div class="code-array-panel" id="code-array-panel-data" data-array-panel="data" role="tabpanel" aria-labelledby="code-array-tab-data">
   <label for="code-array-input">Значения массива</label>
   <textarea id="code-array-input" rows="3" spellcheck="false" placeholder="Например: [2, 4, 6, 8, 10] или вставьте массив из консоли"></textarea>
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
 <p class="code-lab-note">Обычные программы запускаются через серверный runner. Python-код с научными библиотеками (включая NumPy и Matplotlib) автоматически выполняется локально в браузере через WebAssembly (Pyodide); пакеты, присутствующие в каталоге текущей сборки Pyodide, загружаются по импортам при первом запуске. Код в этом режиме не отправляется внешнему компилятору; при первом запуске потребуется загрузить runtime и библиотеки из CDN. Не запускайте незнакомые программы и не вставляйте секретные данные.</p>
 <details><summary>Пример построения графика (Python)</summary><pre>import numpy as np
import matplotlib.pyplot as plt

x = np.linspace(-10, 10, 400)
y = np.sin(x)
plt.figure(figsize=(8, 4))
plt.plot(x, y, label="sin(x)")
plt.title("График функции y = sin(x)")
plt.xlabel("x")
plt.ylabel("y")
plt.grid(True)
plt.legend()
plt.show()</pre><p class="code-lab-note">График отобразится непосредственно под консолью. NumPy и Matplotlib загружаются вместе в браузерный Python runtime — серверный образ Python для этого не требуется.</p></details>
</div>
<script>window.QUIZSPACE_CODE_RUN_URL = <?=json_encode(url("code-run"))?>; window.QUIZSPACE_CSRF = <?=json_encode(csrf())?>;</script>
<script defer src="<?=e(base_url().'/public/js/python-browser-runner.js?v=4')?>"></script>
<script defer src="<?=e(base_url().'/public/js/code-lab.js?v=28')?>"></script>
