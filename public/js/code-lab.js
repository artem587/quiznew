(() => {
  'use strict';
  const language = document.querySelector('#code-language');
  const source = document.querySelector('#code-source');
  const stdin = document.querySelector('#code-stdin');
  const consoleForm = document.querySelector('#code-console-form');
  const consoleInput = document.querySelector('#code-console-input');
  const consoleSend = document.querySelector('#code-console-send');
  const consoleHistory = document.querySelector('#code-console-history');
  const consoleStatus = document.querySelector('#code-console-status');
  const consoleClearInput = document.querySelector('#code-console-clear-input');
  const consoleFinish = document.querySelector('#code-console-finish');
  const output = document.querySelector('#code-output');
  const plots = document.querySelector('#code-plots');
  const run = document.querySelector('#code-run');
  const clear = document.querySelector('#code-clear');
  const reset = document.querySelector('#code-reset');
  const editorStatus = document.querySelector('#code-editor-status');
  const downloadButton = document.querySelector('#code-download');
  const gameTemplateButton = document.querySelector('#code-game-template');
  const gamePreview = document.querySelector('#code-game-preview');
  const gameFrame = document.querySelector('#code-game-frame');
  const gameReload = document.querySelector('#code-game-reload');
  const gamePreviewButton = document.querySelector('#code-preview-game');
  const arrayInput = document.querySelector('#code-array-input');
  const arrayType = document.querySelector('#code-array-type');
  const arrayChart = document.querySelector('#code-array-chart');
  const arrayStatus = document.querySelector('#code-array-status');
  const arrayFromOutput = document.querySelector('#code-array-from-output');
  const arrayBuild = document.querySelector('#code-array-build');
  let lastProgramOutput = '';
  if (!language || !source || !output || !run) return;

  const examples = {
    python: 'import math\n\nvalues = [round(math.sin(x / 10), 4) for x in range(0, 63, 5)]\nprint("Массив:", values)\nprint("Сумма:", sum(values))',
    c: '#include <stdio.h>\n\nint main(void) {\n    int values[] = {2, 4, 6, 8, 10};\n    int n = sizeof(values) / sizeof(values[0]);\n    for (int i = 0; i < n; i++) printf("%d ", values[i]);\n    printf("\\n");\n    return 0;\n}',
    cpp: '#include <iostream>\n#include <vector>\n\nint main() {\n    std::vector<int> values{2, 4, 6, 8, 10};\n    for (int value : values) std::cout << value << " ";\n    std::cout << "\\n";\n    return 0;\n}',
    java: 'import java.util.Arrays;\n\npublic class Main {\n    public static void main(String[] args) {\n        int[] values = {2, 4, 6, 8, 10};\n        System.out.println(Arrays.toString(values));\n    }\n}',
    javascript: 'const values = Array.from({length: 5}, (_, i) => (i + 1) * 2);\nconsole.log("Массив:", values);\nconsole.log("Сумма:", values.reduce((a, b) => a + b, 0));',
    html: '<!doctype html>\n<html lang="ru">\n<head>\n<meta charset="utf-8">\n<meta name="viewport" content="width=device-width,initial-scale=1">\n<title>Поймай звёздочку</title>\n<style>\n*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:linear-gradient(140deg,#172554,#7c3aed);font:600 18px system-ui;color:white}.game{text-align:center;width:min(92vw,620px);padding:24px;border-radius:5px;background:#ffffff18;box-shadow:0 20px 60px #080b2580}button{font:inherit;color:#172554;background:#fde68a;border:0;border-radius:5px;padding:12px 20px;cursor:pointer}#field{height:300px;position:relative;margin-top:18px;border-radius:5px;background:#0f172a88;overflow:hidden}.star{position:absolute;border:0;border-radius:5px;padding:0;width:54px;height:54px;font-size:30px;animation:pop .25s ease-out}@keyframes pop{from{transform:scale(.2)}to{transform:scale(1)}}\n</style>\n</head>\n<body><main class="game"><h1>Поймай звёздочку ⭐</h1><p>Очки: <b id="score">0</b> · Время: <b id="time">20</b></p><button id="start">Начать игру</button><div id="field" aria-label="Игровое поле"></div></main>\n<script>\nconst field=document.querySelector("#field"),scoreEl=document.querySelector("#score"),timeEl=document.querySelector("#time");let score=0,left=20,timer=0,spawn=0;function finish(){clearInterval(timer);clearInterval(spawn);field.replaceChildren();document.querySelector("#start").disabled=false}function showStar(){field.replaceChildren();const star=document.createElement("button");star.className="star";star.textContent="⭐";star.style.left=Math.random()*Math.max(0,field.clientWidth-58)+"px";star.style.top=Math.random()*Math.max(0,field.clientHeight-58)+"px";star.onclick=()=>{scoreEl.textContent=++score;showStar()};field.append(star)}document.querySelector("#start").onclick=()=>{score=0;left=20;scoreEl.textContent=score;timeEl.textContent=left;document.querySelector("#start").disabled=true;showStar();spawn=setInterval(showStar,1100);timer=setInterval(()=>{timeEl.textContent=--left;if(left<=0)finish()},1000)};\n</script></body></html>'
  };
  const modes = { python: 'python', c: 'text/x-csrc', cpp: 'text/x-c++src', java: 'text/x-java', javascript: 'javascript', html: 'htmlmixed' };
  const languageNames = { python: 'Python', c: 'C', cpp: 'C++', java: 'Java', javascript: 'JavaScript' };
  const draftScope = source.dataset.draftKey || '';
  const savedKey = key => `quizspace-code-${draftScope ? `${draftScope}-` : ''}${key}`;
  let editor = null;
  let compilerCatalogPromise = null;
  let serverSaveTimer = 0;
  let serverSaveSequence = 0;
  let serverSaveBusy = false;
  let interactivePythonState = null;
  let interactiveConsoleState = null;

  function currentCode() { return editor ? editor.getValue() : source.value; }
  function setCode(value) { if (editor) editor.setValue(value); else source.value = value; }
  function loadDraft(key) { try { return localStorage.getItem(savedKey(key)); } catch (_) { return null; } }
  function modeFor(key) { return modes[key] || 'text'; }
  function editorTheme() { return document.documentElement.dataset.theme === 'dark' ? 'material-darker' : 'default'; }

  function serverDraftStatus(text, bad = false) {
    const status = document.querySelector('#code-draft-status');
    if (!status) return;
    status.textContent = text;
    status.classList.toggle('is-error', bad);
  }

  async function saveDraftToServer() {
    if (!window.QUIZSPACE_CODE_DRAFT_SAVE_URL) return;
    const sequence = ++serverSaveSequence;
    if (serverSaveBusy) {
      window.setTimeout(() => { if (sequence === serverSaveSequence) saveDraftToServer(); }, 350);
      return;
    }
    serverSaveBusy = true;
    serverDraftStatus('Зберігаю чернетку на сервері…');
    try {
      const response = await fetch(window.QUIZSPACE_CODE_DRAFT_SAVE_URL, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-QuizSpace-CSRF': window.QUIZSPACE_CSRF || '' },
        body: JSON.stringify({ source: currentCode(), stdin: stdin?.value || '', language: language.value })
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok || !data.ok) throw new Error(data.error || `HTTP ${response.status}`);
      if (sequence === serverSaveSequence) serverDraftStatus('✓ Чернетка збережена на сервері');
    } catch (error) {
      if (sequence === serverSaveSequence) serverDraftStatus('Чернетка збережена локально; серверне збереження недоступне: ' + (error.message || 'помилка'), true);
    } finally {
      serverSaveBusy = false;
    }
  }

  function saveDraft() {
    try {
      localStorage.setItem(savedKey(language.value), currentCode());
      localStorage.setItem(savedKey('stdin'), stdin?.value || '');
    } catch (_) { /* browser storage may be disabled */ }
    if (window.QUIZSPACE_CODE_DRAFT_SAVE_URL) {
      if (serverSaveTimer) window.clearTimeout(serverSaveTimer);
      serverSaveTimer = window.setTimeout(saveDraftToServer, 850);
    }
  }

  function setArrayTab(name) {
    document.querySelectorAll('[data-array-tab]').forEach(button => {
      const active = button.dataset.arrayTab === name;
      if (button.hasAttribute('role') && button.getAttribute('role') === 'tab') {
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-selected', active ? 'true' : 'false');
      }
    });
    document.querySelectorAll('[data-array-panel]').forEach(panel => {
      panel.hidden = panel.dataset.arrayPanel !== name;
    });
  }

  function firstArrayLiteral(text) {
    const value = String(text || '');
    for (let start = 0; start < value.length; start++) {
      if (value[start] !== '[') continue;
      let depth = 0;
      for (let end = start; end < value.length; end++) {
        if (value[end] === '[') depth++;
        else if (value[end] === ']') depth--;
        if (depth === 0) {
          const candidate = value.slice(start, end + 1);
          if (/\d/.test(candidate)) return candidate;
          start = end;
          break;
        }
      }
    }
    // C/C++/Java programs often print array elements as a plain numeric row
    // instead of using square brackets. Recognize labelled or bare rows too.
    const numericPattern = /^[+\-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+\-]?\d+)?(?:[\s,;]+[+\-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+\-]?\d+)?)+$/;
    const lines = value.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    for (const line of lines) {
      const candidate = line.replace(/^[^:=]{1,48}[:=]\s*/, '').trim();
      if (numericPattern.test(candidate)) return `[${candidate.split(/[\s,;]+/).join(', ')}]`;
    }
    const numericOnlyLines = lines.filter(line => numericPattern.test(line));
    if (numericOnlyLines.length > 1) {
      return `[${numericOnlyLines.join(' ').trim().split(/[\s,;]+/).join(', ')}]`;
    }
    return '';
  }

  function numericValues(text) {
    const matches = String(text || '').match(/[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?/g) || [];
    return matches.map(Number).filter(Number.isFinite);
  }

  function parseArraySeries(raw) {
    let value = String(raw || '').trim();
    if (!value) throw new Error('Введите массив чисел.');
    const literal = firstArrayLiteral(value);
    if (literal) value = literal;
    let series = [];
    try {
      const parsed = JSON.parse(value);
      if (Array.isArray(parsed)) {
        if (parsed.length && parsed.every(item => Array.isArray(item))) {
          series = parsed.map(row => row.map(Number).filter(Number.isFinite));
        } else {
          series = [parsed.map(Number).filter(Number.isFinite)];
        }
      }
    } catch (_) { /* Python/NumPy arrays are parsed below. */ }
    if (!series.length) {
      // NumPy may print a matrix as adjacent rows without commas.
      // Each bracketed row is treated as a separate data series.
      const rows = value.match(/\[[^\[\]]+\]/g) || [];
      if (rows.length > 1) series = rows.map(row => numericValues(row));
      else series = [numericValues(value)];
    }
    series = series.filter(row => row.length > 0);
    if (!series.length || !series.some(row => row.length >= 2)) {
      throw new Error('Не удалось найти минимум два числовых значения. Используйте формат [1, 2, 3, 4].');
    }
    return series;
  }

  function renderArrayChart(series, type) {
    if (!arrayChart) return;
    const NS = 'http://www.w3.org/2000/svg';
    const legendRows = series.length > 1 ? Math.ceil(series.length / 5) : 0;
    const width = 820, height = 420 + legendRows * 18;
    const margin = { top: 26 + legendRows * 18, right: 28, bottom: 58, left: 76 };
    const plotW = width - margin.left - margin.right;
    const plotH = height - margin.top - margin.bottom;
    let min = 0, max = 0;
    series.forEach(row => row.forEach(value => {
      min = Math.min(min, value);
      max = Math.max(max, value);
    }));
    if (min === max) { min -= 1; max += 1; }
    const padding = (max - min) * 0.08;
    min -= padding; max += padding;
    const y = value => margin.top + (max - value) / (max - min) * plotH;
    const maxLength = series.reduce((max, row) => Math.max(max, row.length), 0);
    const x = index => margin.left + (maxLength <= 1 ? plotW / 2 : index / (maxLength - 1) * plotW);
    const svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', type === 'bar' ? 'Столбчатый график массива' : 'Линейный график массива');
    svg.classList.add('code-array-svg');
    const add = (tag, attrs = {}, text = '') => {
      const node = document.createElementNS(NS, tag);
      Object.entries(attrs).forEach(([key, val]) => node.setAttribute(key, String(val)));
      if (text !== '') node.textContent = String(text);
      svg.appendChild(node);
      return node;
    };
    const colors = ['#4388e8', '#e47b46', '#28a879', '#9a70d6', '#d4a52e', '#d46a9a', '#54aab7', '#7b8794'];
    const colorForSeries = index => index < colors.length
      ? colors[index]
      : `hsl(${(index * 137.508) % 360} 62% 48%)`;
    for (let tick = 0; tick <= 5; tick++) {
      const value = min + (max - min) * tick / 5;
      const yy = y(value);
      add('line', { x1: margin.left, y1: yy, x2: width - margin.right, y2: yy, class: 'code-array-gridline' });
      add('text', { x: margin.left - 12, y: yy + 4, 'text-anchor': 'end', class: 'code-array-axis-label' }, Number(value.toPrecision(4)).toString());
    }
    add('line', { x1: margin.left, y1: margin.top, x2: margin.left, y2: height - margin.bottom, class: 'code-array-axis' });
    add('line', { x1: margin.left, y1: height - margin.bottom, x2: width - margin.right, y2: height - margin.bottom, class: 'code-array-axis' });
    const baseY = y(0);
    if (type === 'bar') {
      const groupW = plotW / Math.max(1, maxLength);
      const barW = Math.max(2, Math.min(36, groupW * 0.78 / series.length));
      series.forEach((row, rowIndex) => row.forEach((value, index) => {
        const center = margin.left + (index + 0.5) * groupW;
        const xx = center - (series.length * barW) / 2 + rowIndex * barW;
        const yy = y(value);
        add('rect', { x: xx, y: Math.min(yy, baseY), width: barW - 1, height: Math.max(1, Math.abs(baseY - yy)), rx: 3, fill: colorForSeries(rowIndex), class: 'code-array-bar' });
      }));
    } else {
      series.forEach((row, rowIndex) => {
        const points = row.map((value, index) => `${x(index)},${y(value)}`).join(' ');
        add('polyline', { points, fill: 'none', stroke: colorForSeries(rowIndex), 'stroke-width': 3.2, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'code-array-line' });
        if (row.length <= 80) row.forEach((value, index) => add('circle', { cx: x(index), cy: y(value), r: 4, fill: colorForSeries(rowIndex), class: 'code-array-point' }));
      });
    }
    const labelStep = Math.max(1, Math.ceil(maxLength / 10));
    for (let i = 0; i < maxLength; i += labelStep) {
      add('text', { x: x(i), y: height - margin.bottom + 24, 'text-anchor': 'middle', class: 'code-array-axis-label' }, String(i));
    }
    add('text', { x: margin.left + plotW / 2, y: height - 12, 'text-anchor': 'middle', class: 'code-array-axis-title' }, 'Индекс элемента массива');
    if (series.length > 1) {
      series.forEach((row, i) => {
        const lx = margin.left + (i % 5) * 142;
        const ly = 12 + Math.floor(i / 5) * 18;
        add('line', { x1: lx, y1: ly, x2: lx + 22, y2: ly, stroke: colorForSeries(i), 'stroke-width': 4, 'stroke-linecap': 'round' });
        add('text', { x: lx + 29, y: ly + 4, class: 'code-array-legend' }, `Ряд ${i + 1}`);
      });
    }
    arrayChart.replaceChildren(svg);
  }

  if (arrayFromOutput) arrayFromOutput.addEventListener('click', () => {
    const found = firstArrayLiteral(lastProgramOutput);
    if (!found) {
      if (arrayStatus) arrayStatus.textContent = 'В выводе не найден массив в квадратных скобках. Вставьте значения вручную.';
      return;
    }
    if (arrayInput) arrayInput.value = found;
    if (arrayStatus) arrayStatus.textContent = 'Массив извлечён из последнего вывода программы. Можно строить график.';
    setArrayTab('data');
  });
  if (arrayBuild) arrayBuild.addEventListener('click', () => {
    try {
      const series = parseArraySeries(arrayInput?.value || '');
      renderArrayChart(series, arrayType?.value || 'line');
      const points = series.map(row => row.length).join(', ');
      if (arrayStatus) arrayStatus.textContent = `Готово: ${series.length} ряд(а), количество значений: ${points}.`;
      const chartTab = document.querySelector('#code-array-tab-chart');
      if (chartTab) chartTab.disabled = false;
      setArrayTab('chart');
    } catch (error) {
      if (arrayStatus) arrayStatus.textContent = error.message || 'Не удалось построить график.';
    }
  });
  document.querySelectorAll('[data-array-tab]').forEach(button => button.addEventListener('click', () => {
    if (button.dataset.arrayTab === 'chart' && button.disabled) return;
    setArrayTab(button.dataset.arrayTab);
  }));

  function rememberProgramOutput(text) {
    lastProgramOutput = String(text || '');
    if (parsePrintedPlotProtocol(lastProgramOutput)) return;
    if (arrayInput && !arrayInput.value.trim()) {
      const found = firstArrayLiteral(lastProgramOutput);
      if (found) {
        arrayInput.value = found;
        if (arrayStatus) arrayStatus.textContent = 'Массив найден в выводе программы. Перейдите к построению графика.';
      }
    }
  }

  function parsePrintedPlotProtocol(text, sourceText = '') {
    const value = String(text || '');
    const marker = /^###(line(?:-[^#]+)?|table)##([^#]*)##\s*$/gm;
    const matches = [...value.matchAll(marker)];
    if (!matches.some(match => match[1] === 'line' || match[1].startsWith('line-'))) return null;
    const charts = [];
    let table = null;
    const num = '[+-]?(?:\\d+\\.?\\d*|\\.\\d+)(?:[eE][+-]?\\d+)?';
    for (let i = 0; i < matches.length; i++) {
      const markerMatch = matches[i];
      const start = markerMatch.index + markerMatch[0].length;
      const end = i + 1 < matches.length ? matches[i + 1].index : value.length;
      const body = value.slice(start, end).trim();
      if (markerMatch[1] === 'table') {
        const rows = [];
        body.split(/\r?\n/).forEach(line => {
          const split = line.indexOf('$');
          if (split < 0) return;
          const label = line.slice(0, split).trim();
          const cells = line.slice(split + 1).trim().replace(/^\[|\]$/g, '').split(/,\s*/).map(cell => cell.trim().replace(/^['"]|['"]$/g, ''));
          if (label && cells.length) rows.push([label, ...cells]);
        });
        if (rows.length) table = { title: markerMatch[2], rows };
        continue;
      }
      const chunks = body.split(/^\s*#\s*$/m).map(chunk => {
        const series = [];
        chunk.split(/\r?\n/).forEach(line => {
          const split = line.indexOf('$');
          if (split < 0) return;
          const sourceLabel = line.slice(0, split).trim();
          const styleMatch = sourceLabel.match(/-(Solid|Dash|Dashed|Dotted)(?:-(circle|square|triangle|x))?$/i);
          const label = styleMatch ? sourceLabel.slice(0, styleMatch.index) : sourceLabel;
          const raw = line.slice(split + 1);
          const pairPattern = new RegExp(`\\[\\s*(${num})\\s*,\\s*(${num})\\s*\\]`, 'g');
          let points = [...raw.matchAll(pairPattern)].map(pair => [Number(pair[1]), Number(pair[2])]);
          if (points.length < 2) {
            let values = [];
            const arrayText = raw.match(/\[[^\]]*\]/)?.[0];
            if (arrayText) {
              try {
                const parsed = JSON.parse(arrayText);
                if (Array.isArray(parsed)) values = parsed.map(Number).filter(Number.isFinite);
              } catch (_) { values = numericValues(arrayText); }
            }
            const stepMatch = String(sourceText).match(/^\s*dt\s*=\s*([+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)/m);
            const step = stepMatch ? Number(stepMatch[1]) : 1;
            points = values.map((value, index) => [index * step, value]);
          }
          if (points.length > 1) series.push({ label, points, dashed: !!styleMatch && !/solid/i.test(styleMatch[1]), marker: styleMatch?.[2]?.toLowerCase() || '' });
        });
        return { series };
      }).filter(plot => plot.series.length);
      if (chunks.length && !/T\s*=/.test(body)) {
        const series = chunks.flatMap(plot => plot.series);
        if (series.length) chunks.splice(0, chunks.length, { series });
      }
      const axes = markerMatch[1] === 'line' ? [] : markerMatch[1].slice('line-'.length).split(/-(?=[^-]*$)/);
      if (chunks.length) charts.push({ title: markerMatch[2], xLabel: axes[0] || 'x', yLabel: axes[1] || axes[0] || 'y', subplots: chunks });
    }
    return charts.length ? { charts, table } : null;
  }

  function renderPrintedSubplot(svg, subplot, xLabel, yLabel) {
    const NS = 'http://www.w3.org/2000/svg';
    const width = 820, height = 310;
    const margin = { top: 42, right: 22, bottom: 48, left: 70 };
    const plotW = width - margin.left - margin.right;
    const plotH = height - margin.top - margin.bottom;
    const all = subplot.series.flatMap(series => series.points);
    let minX = Math.min(...all.map(point => point[0]));
    let maxX = Math.max(...all.map(point => point[0]));
    let minY = Math.min(...all.map(point => point[1]));
    let maxY = Math.max(...all.map(point => point[1]));
    if (minX === maxX) { minX -= 1; maxX += 1; }
    if (minY === maxY) { minY -= 1; maxY += 1; }
    const padX = (maxX - minX) * 0.02, padY = (maxY - minY) * 0.08;
    minX -= padX; maxX += padX; minY -= padY; maxY += padY;
    const px = x => margin.left + (x - minX) / (maxX - minX) * plotW;
    const py = y => margin.top + (maxY - y) / (maxY - minY) * plotH;
    const add = (tag, attrs, text = '') => {
      const node = document.createElementNS(NS, tag);
      Object.entries(attrs).forEach(([key, item]) => node.setAttribute(key, String(item)));
      if (text) node.textContent = text;
      svg.appendChild(node);
      return node;
    };
    const colors = ['#4388e8', '#e47b46', '#28a879', '#9a70d6', '#d4a52e', '#d46a9a'];
    for (let tick = 0; tick <= 4; tick++) {
      const xv = minX + (maxX - minX) * tick / 4;
      const yv = minY + (maxY - minY) * tick / 4;
      add('line', { x1: px(xv), y1: margin.top, x2: px(xv), y2: height - margin.bottom, class: 'code-array-gridline' });
      add('line', { x1: margin.left, y1: py(yv), x2: width - margin.right, y2: py(yv), class: 'code-array-gridline' });
      add('text', { x: px(xv), y: height - margin.bottom + 20, 'text-anchor': 'middle', class: 'code-array-axis-label' }, Number(xv.toPrecision(4)).toString());
      add('text', { x: margin.left - 9, y: py(yv) + 4, 'text-anchor': 'end', class: 'code-array-axis-label' }, Number(yv.toPrecision(4)).toString());
    }
    add('line', { x1: margin.left, y1: margin.top, x2: margin.left, y2: height - margin.bottom, class: 'code-array-axis' });
    add('line', { x1: margin.left, y1: height - margin.bottom, x2: width - margin.right, y2: height - margin.bottom, class: 'code-array-axis' });
    subplot.series.forEach((series, index) => {
      const color = colors[index % colors.length];
      const points = series.points.map(point => `${px(point[0])},${py(point[1])}`).join(' ');
      add('polyline', { points, fill: 'none', stroke: color, 'stroke-width': 2, 'stroke-dasharray': series.dashed ? '7 5' : '', 'stroke-linecap': 'round', 'stroke-linejoin': 'round' });
      if (series.marker) series.points.forEach(point => {
        const cx = px(point[0]), cy = py(point[1]);
        if (series.marker === 'circle') add('circle', { cx, cy, r: 3.5, fill: color, stroke: 'var(--surface)', 'stroke-width': 1 });
        else if (series.marker === 'square') add('rect', { x: cx - 3.5, y: cy - 3.5, width: 7, height: 7, fill: color, stroke: 'var(--surface)', 'stroke-width': 1 });
        else if (series.marker === 'triangle') add('path', { d: `M ${cx} ${cy - 4} L ${cx + 4} ${cy + 3} L ${cx - 4} ${cy + 3} Z`, fill: color });
        else if (series.marker === 'x') {
          add('line', { x1: cx - 3, y1: cy - 3, x2: cx + 3, y2: cy + 3, stroke: color, 'stroke-width': 1.5 });
          add('line', { x1: cx - 3, y1: cy + 3, x2: cx + 3, y2: cy - 3, stroke: color, 'stroke-width': 1.5 });
        }
      });
      const lx = margin.left + index * 225;
      add('line', { x1: lx, y1: 18, x2: lx + 20, y2: 18, stroke: color, 'stroke-width': 3, 'stroke-dasharray': series.dashed ? '7 5' : '' });
      add('text', { x: lx + 26, y: 22, class: 'code-array-legend' }, series.label);
    });
    add('text', { x: margin.left + plotW / 2, y: height - 8, 'text-anchor': 'middle', class: 'code-array-axis-title' }, xLabel);
    add('text', { x: 15, y: margin.top + plotH / 2, 'text-anchor': 'middle', class: 'code-array-axis-title', transform: `rotate(-90 15 ${margin.top + plotH / 2})` }, yLabel);
  }

  function renderPrintedPlotProtocol(protocol) {
    protocol.charts.forEach(chart => {
      const section = document.createElement('section');
      section.className = 'code-output-plot-group';
      const heading = document.createElement('h3');
      heading.textContent = chart.title;
      section.appendChild(heading);
      const grid = document.createElement('div');
      grid.className = 'code-output-subplots';
      chart.subplots.forEach((subplot, index) => {
        const card = document.createElement('figure');
        card.className = 'code-output-subplot';
        const caption = document.createElement('figcaption');
        caption.textContent = (subplot.series[0].label.match(/T\s*=\s*[^,]+/i) || [])[0] || 'Порівняння серій';
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 820 310');
        svg.setAttribute('role', 'img');
        svg.setAttribute('aria-label', `${chart.title}, ${caption.textContent}`);
        svg.classList.add('code-array-svg');
        renderPrintedSubplot(svg, subplot, chart.xLabel, chart.yLabel);
        card.append(caption, svg);
        grid.appendChild(card);
      });
      section.appendChild(grid);
      plots?.appendChild(section);
    });
    if (protocol.table) {
      const section = document.createElement('section');
      section.className = 'code-output-plot-group';
      const heading = document.createElement('h3');
      heading.textContent = protocol.table.title;
      section.appendChild(heading);
      const table = document.createElement('table');
      table.className = 'code-output-parameter-table';
      protocol.table.rows.forEach((row, index) => {
        const tr = document.createElement('tr');
        row.forEach(cell => {
          const td = document.createElement(index === 0 ? 'th' : 'td');
          td.textContent = cell;
          tr.appendChild(td);
        });
        table.appendChild(tr);
      });
      section.appendChild(table);
      plots?.appendChild(section);
    }
  }

  function clearPlots() { if (plots) plots.replaceChildren(); }
  function showResult(text, images = []) {
    const protocol = parsePrintedPlotProtocol(text, currentCode());
    output.textContent = protocol ? 'Графики из вывода построены ниже.' : (text || 'Выполнение завершено без текстового вывода.');
    clearPlots();
    if (protocol) renderPrintedPlotProtocol(protocol);
    if (!plots || !images.length) return;
    images.forEach((base64, index) => {
      if (typeof base64 !== 'string' || !base64.startsWith('iVBORw0KGgo')) return;
      const figure = document.createElement('figure');
      figure.className = 'code-lab-plot';
      const img = document.createElement('img');
      img.alt = `График ${index + 1}, построенный программой Python`;
      img.loading = 'eager';
      img.decoding = 'async';
      img.src = `data:image/png;base64,${base64}`;
      img.addEventListener('error', () => { img.remove(); const note = document.createElement('p'); note.textContent = 'Не удалось отобразить PNG графика. Попробуйте уменьшить размер изображения.'; figure.append(note); }, { once: true });
      const caption = document.createElement('figcaption');
      caption.textContent = `График ${index + 1}`;
      figure.append(img, caption);
      plots.appendChild(figure);
    });
  }

  function invalidateInteractiveSession() {
    if (!interactivePythonState && !interactiveConsoleState) return;
    interactivePythonState = null;
    interactiveConsoleState = null;
    syncConsoleSessionUi();
    if (consoleStatus) consoleStatus.textContent = 'Код изменён. Нажмите «Запустить», чтобы начать новый сценарий.';
  }

  function initEditor() {
    if (window.CodeMirror && typeof window.CodeMirror.fromTextArea === 'function') {
      editor = window.CodeMirror.fromTextArea(source, {
        mode: modeFor(language.value), theme: editorTheme(), lineNumbers: true, readOnly: source.hasAttribute('readonly'),
        indentUnit: 4, tabSize: 4, indentWithTabs: false, lineWrapping: false,
        matchBrackets: true, autoCloseBrackets: true, viewportMargin: 80,
        extraKeys: { 'Ctrl-Enter': runCode, 'Cmd-Enter': runCode, Tab: cm => cm.execCommand('indentMore') }
      });
      editor.on('change', () => { invalidateInteractiveSession(); saveDraft(); });
      if (editorStatus) editorStatus.textContent = 'CodeMirror · підсвічування синтаксису активне';
      editor.refresh();
      if ('MutationObserver' in window) {
        const themeObserver = new MutationObserver(() => editor && editor.setOption('theme', editorTheme()));
        themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
      }
    } else if (editorStatus) editorStatus.textContent = 'Звичайний редактор (CodeMirror CDN недоступний)';
  }

  function selectCompiler(catalog, key) {
    // The Code Lab label explicitly promises Node.js. Wandbox also publishes
    // SpiderMonkey under the generic JavaScript language, so do not select the
    // first generic JavaScript entry by accident.
    if (key === 'javascript') {
      const nodeCandidates = catalog.filter(item => {
        const name = String(item.name || '');
        const runtimeLanguage = String(item.language || '');
        return /node(?:\.js)?/i.test(name) || /javascript-c/i.test(runtimeLanguage);
      });
      const stableNode = nodeCandidates.filter(item => !/(head|trunk|experimental|snapshot)/i.test(String(item.name || '')));
      return (stableNode.length ? stableNode : nodeCandidates)[0] || null;
    }
    const expected = languageNames[key];
    const candidates = catalog.filter(item => String(item.language || '').toLowerCase() === expected.toLowerCase());
    if (candidates.length) {
      const stable = candidates.filter(item => !/(head|trunk|experimental|snapshot)/i.test(String(item.name || '')));
      return (stable.length ? stable : candidates)[0];
    }
    return null;
  }
  function getCompilerCatalog() {
    if (!compilerCatalogPromise) compilerCatalogPromise = fetch('https://wandbox.org/api/list.json', { mode: 'cors', credentials: 'omit', cache: 'force-cache' })
      .then(response => { if (!response.ok) throw new Error(`Wandbox list HTTP ${response.status}`); return response.json(); })
      .then(data => { if (!Array.isArray(data)) throw new Error('Некорректный список компиляторов.'); return data; })
      .catch(error => { compilerCatalogPromise = null; throw error; });
    return compilerCatalogPromise;
  }
  function prepareWandboxJavaSource(sourceText) {
    let code = String(sourceText || '');
    if (/^\s*package\s+[A-Za-z_$][A-Za-z0-9_$.]*\s*;/m.test(code)) {
      throw new Error('Wandbox поддерживает Java-код только в пакете по умолчанию. Удалите package или используйте настроенный Piston/Judge0 runner.');
    }
    const publicMatch = code.match(/^\s*public\s+(?:(?:abstract|final|sealed|non-sealed)\s+)*(?:class|record)\s+([A-Za-z_$][A-Za-z0-9_$]*)\b/m);
    const mainMatch = code.match(/^\s*(?:(?:abstract|final|sealed|non-sealed)\s+)*class\s+(Main)\b/m);
    const anyClassMatch = code.match(/^\s*(?:(?:abstract|final|sealed|non-sealed)\s+)*class\s+([A-Za-z_$][A-Za-z0-9_$]*)\b/m);
    const entryClass = (publicMatch || mainMatch || anyClassMatch || [null, null])[1];
    if (!entryClass || entryClass === 'prog') return code;

    // Wandbox compiles Java as prog.java and launches class prog.
    // Preserve comments and Java string/character/text-block literals.
    const protectedParts = code.split(/("{3}[\s\S]*?"{3}|\/\*[\s\S]*?\*\/|\/\/[^\r\n]*|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')/g);
    const identifier = new RegExp(`(?<![A-Za-z0-9_$])${entryClass.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(?![A-Za-z0-9_$])`, 'g');
    for (let i = 0; i < protectedParts.length; i += 2) protectedParts[i] = protectedParts[i].replace(identifier, 'prog');
    return protectedParts.join('');
  }

  async function runViaBrowserWandbox(payload) {
    const catalog = await getCompilerCatalog();
    const selected = selectCompiler(catalog, payload.language);
    if (!selected) throw new Error(`Wandbox не опубликовал компилятор для ${languageNames[payload.language]}.`);
    const response = await fetch('https://wandbox.org/api/compile.json', {
      method: 'POST', mode: 'cors', credentials: 'omit',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify({ compiler: selected.name, code: payload.language === 'java' ? prepareWandboxJavaSource(payload.source) : payload.source, stdin: payload.stdin, options: '', 'compiler-option-raw': '', 'runtime-option-raw': '', save: false }),
      signal: (window.AbortSignal && typeof window.AbortSignal.timeout === 'function') ? window.AbortSignal.timeout(18000) : undefined
    });
    if (!response.ok) throw new Error(`Wandbox недоступен (HTTP ${response.status}).`);
    const data = await response.json();
    return { compile: { output: [data.compiler_error, data.compiler_message].filter(Boolean).join('\n') }, run: { stdout: data.program_output || '', stderr: data.program_error || '', code: Number(data.status ?? 0) } };
  }

  function detectPythonPackages(sourceText) {
    const runner = window.QuizSpacePythonRunner;
    const detected = runner && typeof runner.importsFrom === 'function' ? runner.importsFrom(sourceText) : [];
    const names = new Set(detected || []);
    if (/\b(?:pyplot|pylab)\b|\bplt\s*\./i.test(String(sourceText || ''))) names.add('matplotlib');
    return names.size ? [...names] : ['научные пакеты'];
  }

  function needsScientificPython(payload) {
    return payload.language === 'python' && !!window.QuizSpacePythonRunner?.needsBrowserRuntime(payload.source);
  }
  async function runViaPyodide(payload) {
    if (!window.QuizSpacePythonRunner) throw new Error('Браузерний Python runner не завантажився. Оновіть сторінку.');
    return window.QuizSpacePythonRunner.run(payload.source, payload.stdin || '');
  }

  function supportsConsoleInput(lang, code) {
    const text = String(code || '');
    if (lang === 'python') return /\bsys\s*\.\s*stdin\s*\.\s*(?:readline|read)\s*\(/.test(text);
    if (lang === 'c') return /\bscanf_s?\s*\(|\bgetchar(?:_unlocked)?\s*\(|\bfgets\s*\([^;]*\bstdin\b/.test(text);
    if (lang === 'cpp') return /(?:\b(?:std\s*::\s*)?cin\s*>>|\b(?:std\s*::\s*)?cin\s*\.\s*(?:get|getline)\s*\(|\b(?:std\s*::\s*)?getline\s*\(\s*(?:std\s*::\s*)?cin\b|\bscanf_s?\s*\(|\bgetchar\s*\()/.test(text);
    if (lang === 'java') return /\.\s*next(?:Line|Int|Long|Double|Float|Boolean|Byte|Short)?\s*\(|\.\s*readLine\s*\(|System\s*\.\s*in\s*\.\s*read\s*\(|System\s*\.\s*console\s*\(\s*\)\s*\.\s*readLine\s*\(/.test(text);
    if (lang === 'javascript') return /\bprocess\s*\.\s*stdin\b|\breadline\s*\.\s*createInterface\s*\(|\bcreateInterface\s*\(\s*\{[^}]*\binput\s*:\s*process\s*\.\s*stdin|\b(?:rl|readline)\s*\.\s*question\s*\(|readFileSync\s*\(\s*(?:0|\s*['\"](?:\/dev\/stdin|stdin)['\"])/.test(text);
    return false;
  }

  function replayInteractiveSource(state) {
    if (state.language === 'python') return seededInteractiveSource(state);
    let code = String(state.source || '');
    const seed = Number(state.seed) >>> 0;

    if (state.language === 'c' || state.language === 'cpp') {
      // Keep rand() stable when educational examples use srand(time(NULL)).
      code = code.replace(/\bsrand\s*\(\s*(?:\(\s*(?:unsigned(?:\s+int)?|unsigned\s+long)\s*\)\s*)?time\s*\(\s*(?:NULL|0)\s*\)\s*\)/g, `srand(${seed}u)`);
      return code;
    }

    if (state.language === 'java') {
      // Keep Java source untouched. Injecting a seeded Random field into only
      // the first class broke programs where helper classes also call Math.random().
      // The remote runner is a fresh process for each buffered stdin replay, so
      // Java's random sequence cannot be preserved safely without rewriting code.
      return code;
    }

    if (state.language === 'javascript') {
      const prelude = `let __quizspaceSeed = ${seed} >>> 0;\nMath.random = function () { __quizspaceSeed = (1664525 * __quizspaceSeed + 1013904223) >>> 0; return __quizspaceSeed / 4294967296; };\n`;
      return prelude + code;
    }
    return code;
  }

  function syncConsoleSessionUi() {
    const active = !!(interactivePythonState || interactiveConsoleState);
    if (consoleFinish) consoleFinish.hidden = !active;
    if (consoleInput && active) consoleInput.placeholder = 'Следующий ответ…';
    else if (consoleInput) consoleInput.placeholder = 'Введите строку для программы…';
  }

  async function runRemoteObject(payload) {
    let data = null;
    let backendFailure = '';
    try {
      const response = await fetch(window.QUIZSPACE_CODE_RUN_URL || 'index.php?url=code-run', {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-QuizSpace-CSRF': (window.QUIZSPACE_CSRF || '') },
        body: JSON.stringify(payload)
      });
      const raw = await response.text();
      try { data = JSON.parse(raw); } catch (_) { data = {}; }
      if (response.ok && data && typeof data === 'object' && data.run) { data.__runner = 'QuizSpace runner'; return data; }
      if (response.status === 401 || response.status === 403 || response.status === 419) {
        throw new Error(data.error || 'Сессия истекла или нет доступа. Обновите страницу и войдите снова.');
      }
      if (response.status >= 400 && response.status < 500) throw new Error(data.error || `сервер отклонил запрос (HTTP ${response.status})`);
      if (response.ok) throw new Error('Сервер Code Lab вернул неожиданный ответ. Обновите страницу и попробуйте снова.');
      backendFailure = data.error || `сервер вернул HTTP ${response.status}`;
    } catch (error) {
      if (error.message && /Сессия истекла|нет доступа|CSRF|войдите|отклонил запрос|неожиданный ответ/i.test(error.message)) throw error;
      backendFailure = error.message || 'серверный исполнитель недоступен';
    }
    try {
      const browserResult = await runViaBrowserWandbox(payload);
      browserResult.__runner = 'Wandbox · резервный браузерный запуск';
      return browserResult;
    } catch (browserError) {
      throw new Error(`Серверный runner: ${backendFailure}. Резервный запуск: ${browserError.message || 'не удалось подключиться к Wandbox'}`);
    }
  }

  async function runRemotePayload(payload) {
    const data = await runRemoteObject(payload);
    return formatResult(data, data.__runner || 'Внешний runner');
  }

  async function runInteractivePythonPayload(payload) {
    try {
      const data = await runRemoteObject(payload);
      const run = data.run || {};
      const stderr = String(run.stderr || '');
      // If the server Python image lacks a library, use the browser Python runtime
      // when possible. EOFError is expected while waiting for the next stdin line.
      if (/ModuleNotFoundError: No module named/.test(stderr)) throw new Error(stderr);
      return { stdout: String(run.stdout || ''), stderr, code: Number(run.code ?? 0), plots: [], runtime: data.__runner || 'QuizSpace runner' };
    } catch (remoteError) {
      if (/Сессия истекла|нет доступа|CSRF|войдите|отклонил запрос/i.test(String(remoteError.message || ''))) throw remoteError;
      try {
        const result = await runViaPyodide(payload);
        return { ...result, runtime: 'Pyodide · Python в браузере' };
      } catch (browserError) {
        throw new Error(`Не сработал серверный ввод (${remoteError.message || 'ошибка runner'}) и браузерный Python (${browserError.message || 'ошибка Pyodide'}).`);
      }
    }
  }

  async function executeBufferedInteractive(state) {
    if (consoleInput) consoleInput.disabled = true;
    if (consoleSend) consoleSend.disabled = true;
    if (consoleStatus) consoleStatus.textContent = 'Передаю накопленные ответы и выполняю сценарий…';
    try {
      const payload = {
        language: state.language,
        source: replayInteractiveSource(state),
        stdin: state.lines.length ? `${state.lines.join('\n')}\n` : ''
      };
      let resultText = '';
      if (state.language === 'python') {
        const result = await runInteractivePythonPayload(payload);
        rememberProgramOutput(result.stdout || '');
        resultText = [
          `[Исполнитель: ${result.runtime || 'Python'}]`,
          result.stdout || '',
          result.stderr ? '[stderr]\n' + result.stderr : '',
          `\nКод завершения: ${result.code}`
        ].filter(Boolean).join('\n');
        showResult(resultText, result.plots);
      } else {
        resultText = await runRemotePayload(payload);
        showResult(resultText);
      }
      state.runs = (state.runs || 0) + 1;
      interactiveConsoleState = state;
      syncConsoleSessionUi();
      if (consoleInput) consoleInput.disabled = false;
      if (consoleSend) consoleSend.disabled = false;
      if (consoleStatus) consoleStatus.textContent = `Передано строк: ${state.lines.length}. Можно вводить следующий ответ. Исполнитель пакетный: при каждом ответе сценарий запускается заново и получает всю историю stdin; состояние процесса между запусками не сохраняется.`;
      consoleInput?.focus();
      return resultText;
    } catch (error) {
      if (consoleInput) consoleInput.disabled = false;
      if (consoleSend) consoleSend.disabled = false;
      if (consoleStatus) consoleStatus.textContent = 'Не удалось выполнить программу. Проверьте код или подключение к исполнителю.';
      throw error;
    }
  }

  function readConsoleLines() {
    const raw = String(stdin?.value || '').replace(/\r\n/g, '\n');
    return raw ? raw.replace(/\n$/, '').split('\n') : [];
  }
  function writeConsoleLines(lines) {
    if (stdin) stdin.value = lines.length ? `${lines.join('\n')}\n` : '';
    if (consoleHistory) {
      consoleHistory.replaceChildren();
      if (!lines.length) return;
      const title = document.createElement('span'); title.className = 'code-console-history-title'; title.textContent = 'Ввод программы'; consoleHistory.append(title);
      lines.forEach(line => {
        const row = document.createElement('div'); row.className = 'code-console-history-line';
        const prompt = document.createElement('span'); prompt.textContent = '›';
        const value = document.createElement('code'); value.textContent = line || ' ';
        row.append(prompt, value); consoleHistory.append(row);
      });
    }
  }
  function seededInteractiveSource(state) {
    const seed = Number(state.seed) || 1;
    let prelude = `import random as __quizspace_random\n__quizspace_random.seed(${seed})\n`;
    if (/\b(?:import\s+numpy|from\s+numpy)\b/.test(state.source)) {
      prelude += `try:\n    import numpy as __quizspace_numpy\n    __quizspace_numpy.random.seed(${seed})\nexcept Exception:\n    pass\n`;
    }
    return prelude + state.source;
  }
  async function executeInteractivePython(state) {
    if (consoleInput) consoleInput.disabled = true;
    if (consoleSend) consoleSend.disabled = true;
    if (consoleStatus) consoleStatus.textContent = 'Выполняю программу и передаю введённые строки…';
    try {
      const result = await runInteractivePythonPayload({
        language: 'python', source: seededInteractiveSource(state),
        stdin: state.lines.length ? `${state.lines.join('\n')}\n` : ''
      });
      const waiting = result.code !== 0 && /EOFError: EOF when reading a line/.test(String(result.stderr || ''));
      const lines = [
        `[Исполнитель: ${result.runtime || 'Python'}]`, result.stdout || '',
        waiting ? '[Ожидается следующая строка ввода]' : (result.stderr ? '[stderr]\n' + result.stderr : ''),
        !waiting ? `\nКод завершения: ${result.code}` : ''
      ].filter(Boolean);
      showResult(lines.join('\n'), result.plots);
      interactivePythonState = waiting ? state : null;
      syncConsoleSessionUi();
      if (consoleInput) {
        consoleInput.disabled = false;
        const prompt = String(result.stdout || '').split('\n').pop().trim();
        consoleInput.placeholder = waiting && prompt ? prompt : (waiting ? 'Программа ждёт ввод…' : 'Введите строку для следующего запуска…');
      }
      if (consoleSend) consoleSend.disabled = false;
      if (consoleStatus) consoleStatus.textContent = waiting
        ? 'Получен конец переданного ввода. Добавьте следующую строку и нажмите Enter: сценарий будет повторён с начала со всеми ответами.'
        : (result.code === 0 ? 'Программа завершена.' : 'Выполнение завершилось с ошибкой.');
      if (waiting) consoleInput?.focus();
      return result;
    } catch (error) {
      interactivePythonState = null;
      if (consoleInput) consoleInput.disabled = false;
      if (consoleSend) consoleSend.disabled = false;
      if (consoleStatus) consoleStatus.textContent = 'Не удалось выполнить программу в браузерном Python.';
      throw error;
    }
  }

  function formatResult(data, sourceLabel) {
    const compile = data.compile && (data.compile.output || data.compile.stderr || data.compile.stdout);
    const result = data.run || {};
    rememberProgramOutput(result.stdout || '');
    const lines = [sourceLabel ? `[Исполнитель: ${sourceLabel}]` : '', compile ? '[Компиляция]\n' + compile : '', result.stdout || '', result.stderr ? '[stderr]\n' + result.stderr : '', result.code !== undefined ? '\nКод завершения: ' + result.code : ''];
    return lines.filter(Boolean).join('\n') || 'Выполнение завершено без текстового вывода.';
  }

  const fileExtensions = { python: 'py', c: 'c', cpp: 'cpp', java: 'java', javascript: 'js', html: 'html' };
  function downloadCurrentFile() {
    const extension = fileExtensions[language.value] || 'txt';
    const blob = new Blob([currentCode()], { type: language.value === 'html' ? 'text/html;charset=utf-8' : 'text/plain;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = language.value === 'java' ? 'Main.java' : `quizspace.${extension}`;
    document.body.append(link); link.click(); link.remove();
    window.setTimeout(() => URL.revokeObjectURL(link.href), 1000);
  }
  function previewHtmlGame() {
    if (!gameFrame || !gamePreview) return;

    // The frame remains sandboxed from the QuizSpace page, while allowing
    // browser dialogs and common controls used by small HTML games.
    const policy = `<meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline' https: blob:; style-src 'unsafe-inline' https:; img-src https: data: blob:; media-src https: data: blob:; font-src https: data:; connect-src https: wss:; frame-src https: data: blob:; worker-src blob:; form-action https:; base-uri 'none'; object-src 'none'">`;
    const bootstrap = `<script>
(() => {
  const notify = payload => { try { parent.postMessage({ __quizspacePreview: true, ...payload }, '*'); } catch (_) {} };
  // srcdoc has an opaque origin in this sandbox. An in-memory Web Storage
  // fallback prevents common localStorage SecurityErrors in simple games.
  const makeStorage = () => {
    const values = Object.create(null);
    return {
      get length() { return Object.keys(values).length; },
      clear() { Object.keys(values).forEach(key => delete values[key]); },
      getItem(key) { key = String(key); return Object.prototype.hasOwnProperty.call(values, key) ? values[key] : null; },
      key(index) { return Object.keys(values)[Number(index)] ?? null; },
      removeItem(key) { delete values[String(key)]; },
      setItem(key, value) { values[String(key)] = String(value); }
    };
  };
  try { Object.defineProperty(window, 'localStorage', { configurable: true, value: makeStorage() }); } catch (_) {}
  try { Object.defineProperty(window, 'sessionStorage', { configurable: true, value: makeStorage() }); } catch (_) {}
  window.addEventListener('error', event => notify({ type: 'error', message: event.message || 'JavaScript error', line: event.lineno || 0 }));
  window.addEventListener('unhandledrejection', event => notify({ type: 'error', message: String(event.reason?.message || event.reason || 'Unhandled Promise rejection') }));
  window.addEventListener('load', () => notify({ type: 'ready' }), { once: true });
})();
<\/script>`;

    let html = String(currentCode() || '').replace(/^\uFEFF/, '').trim();
    const headContent = `<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">${policy}${bootstrap}`;

    if (/<head(?:\s[^>]*)?>/i.test(html)) {
      html = html.replace(/<head(?:\s[^>]*)?>/i, match => match + headContent);
    } else if (/<html(?:\s[^>]*)?>/i.test(html)) {
      html = html.replace(/<html(?:\s[^>]*)?>/i, match => `${match}<head>${headContent}</head>`);
    } else {
      html = `<!doctype html><html><head>${headContent}</head><body>${html}</body></html>`;
    }

    gamePreview.hidden = false;
    output.textContent = 'Загружаю HTML-игру в изолированном окне предпросмотра…';
    gameFrame.srcdoc = html;
  }

  if (gameFrame) {
    gameFrame.addEventListener('load', () => {
      if (language.value === 'html' && output.textContent.startsWith('Загружаю HTML-игру')) {
        output.textContent = 'HTML-страница загружена. Если игра не отображается, проверьте сообщения об ошибках.';
      }
    });
    window.addEventListener('message', event => {
      if (event.source !== gameFrame.contentWindow || !event.data || event.data.__quizspacePreview !== true) return;
      if (event.data.type === 'ready') {
        output.textContent = 'Предпросмотр запущен. Игра работает в отдельном изолированном окне.';
      } else if (event.data.type === 'error') {
        const line = Number(event.data.line) > 0 ? ` (строка ${Number(event.data.line)})` : '';
        output.textContent = `Ошибка в HTML-игре${line}: ${String(event.data.message || 'неизвестная ошибка')}`;
      }
    });
  }
  function syncGamePreviewButton() {
    if (gamePreviewButton) gamePreviewButton.hidden = language.value !== 'html';
  }
  if (downloadButton) downloadButton.addEventListener('click', downloadCurrentFile);
  if (gamePreviewButton) gamePreviewButton.addEventListener('click', previewHtmlGame);
  if (gameReload) gameReload.addEventListener('click', previewHtmlGame);
  if (gameTemplateButton) gameTemplateButton.addEventListener('click', () => {
    language.value = 'html'; setCode(examples.html); if (editor) { editor.setOption('mode', modeFor('html')); editor.refresh(); }
    saveDraft(); syncGamePreviewButton(); previewHtmlGame();
  });

  async function runCode() {
    if (run.disabled) return;
    const payload = { language: language.value, source: currentCode(), stdin: stdin?.value || '' };
    if (!payload.source.trim()) { showResult('Введите исходный код.'); return; }
    const looksLikeJava = /^\s*import\s+(?:java|javax)\./m.test(payload.source)
      || (/\bpublic\s+static\s+void\s+main\s*\(/.test(payload.source)
        && (/\bSystem\s*\.\s*out\s*\.\s*(?:print|println|printf)\s*\(/.test(payload.source)
          || /\b(?:Scanner|BufferedReader)\s+[A-Za-z_$][A-Za-z0-9_$]*\s*=\s*new\s+(?:Scanner|BufferedReader)\b/.test(payload.source)));
    if (payload.language === 'javascript' && looksLikeJava) {
      // Correct the selected language before any request is sent to Node.js.
      // Do not dispatch `change`: it would replace the editor contents with a saved draft.
      language.value = 'java';
      payload.language = 'java';
      if (editor) { editor.setOption('mode', modeFor('java')); editor.refresh(); }
      syncGamePreviewButton();
      saveDraft();
      showResult('Обнаружен Java-код. Язык автоматически переключён с JavaScript (Node.js) на Java. Выполняю…');
    }
    if (payload.source.length > 100000) { showResult('Размер исходного кода не должен превышать 100 КБ.'); return; }
    saveDraft();
    if (language.value === 'html') { previewHtmlGame(); return; }
    if (gamePreview) gamePreview.hidden = true;
    run.disabled = true;
    run.textContent = 'Выполняется…';
    showResult('Подготавливаю среду выполнения…');
    try {
      interactivePythonState = null;
      interactiveConsoleState = null;
      syncConsoleSessionUi();

      if (payload.language === 'python' && /\binput\s*\(/.test(payload.source)) {
        const state = {
          language: 'python', source: payload.source,
          lines: readConsoleLines(),
          seed: Math.floor(Math.random() * 2147483646) + 1
        };
        interactivePythonState = state;
        syncConsoleSessionUi();
        await executeInteractivePython(state);
        return;
      }

      if (supportsConsoleInput(payload.language, payload.source)) {
        const state = {
          language: payload.language, source: payload.source,
          lines: readConsoleLines(),
          seed: Math.floor(Math.random() * 2147483646) + 1,
          runs: 0
        };
        interactiveConsoleState = state;
        syncConsoleSessionUi();
        if (state.lines.length) {
          await executeBufferedInteractive(state);
        } else {
          showResult('[Консольный режим] Программа готова к вводу. Введите первую строку в поле ниже и нажмите Enter — после этого сценарий будет выполнен с переданными ответами.');
          if (consoleStatus) consoleStatus.textContent = 'Ожидается первая строка ввода. После каждого ответа сценарий будет запускаться заново с полной историей stdin; серверный исполнитель не удерживает процесс открытым между ответами.';
          consoleInput?.focus();
        }
        return;
      }

      if (needsScientificPython(payload)) {
        const packages = detectPythonPackages(payload.source);
        showResult(`Загружаю Python WebAssembly и библиотеки: ${packages.join(', ')}. При первом запуске это может занять некоторое время…`);
        try {
          const result = await runViaPyodide(payload);
          rememberProgramOutput(result.stdout || '');
          const lines = ['[Исполнитель: Pyodide · Python в браузере]', result.stdout || '', result.stderr ? '[stderr]\n' + result.stderr : '', `\nКод завершения: ${result.code}`];
          showResult(lines.filter(Boolean).join('\n'), result.plots);
          return;
        } catch (error) {
          throw new Error(`Браузерный Python runtime не запустился: ${error.message || 'неизвестная ошибка'}. Обычный серверный runner не содержит одну или несколько запрошенных научных библиотек, поэтому этот код не был отправлен туда повторно.`);
        }
      }

      let data = null;
      let backendFailure = '';
      try {
        const response = await fetch(window.QUIZSPACE_CODE_RUN_URL || 'index.php?url=code-run', {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-QuizSpace-CSRF': (window.QUIZSPACE_CSRF || '') },
          body: JSON.stringify(payload)
        });
        const raw = await response.text();
        try { data = JSON.parse(raw); } catch (_) { data = {}; }
        if (response.ok && data && typeof data === 'object' && data.run) {
          const stderr = String(data.run.stderr || '');
          if (payload.language === 'java' && /(?:Node\.js|\/prog\.js|Cannot use import statement outside a module)/i.test(stderr)) {
            throw new Error('Сервер ошибочно направил Java-код в Node.js. Выполняю повторную проверку через Java-компилятор Wandbox…');
          }
          if (payload.language === 'python' && /ModuleNotFoundError: No module named ['"](matplotlib|numpy|pandas|scipy|sympy|sklearn)['"]/.test(stderr)) {
            showResult('На серверном Python runtime нет нужной научной библиотеки. Переключаю на браузерный Python WebAssembly…');
            const result = await runViaPyodide(payload);
            rememberProgramOutput(result.stdout || '');
            showResult(['[Исполнитель: Pyodide · Python в браузере]', result.stdout || '', result.stderr ? '[stderr]\n' + result.stderr : '', `\nКод завершения: ${result.code}`].filter(Boolean).join('\n'), result.plots);
          } else {
            showResult(formatResult(data, 'QuizSpace runner'));
          }
          return;
        }
        if (response.status === 401 || response.status === 403 || response.status === 419) {
          throw new Error(data.error || 'Сессия истекла или нет доступа. Обновите страницу и войдите снова.');
        }
        if (response.status >= 400 && response.status < 500) throw new Error(data.error || `сервер отклонил запрос (HTTP ${response.status})`);
        if (response.ok) throw new Error('Сервер Code Lab вернул неожиданный ответ. Обновите страницу и попробуйте снова.');
        backendFailure = data.error || `сервер вернул HTTP ${response.status}`;
      } catch (error) {
        if (error.message && /Сессия истекла|нет доступа|CSRF|войдите|отклонил запрос|неожиданный ответ/i.test(error.message)) throw error;
        backendFailure = error.message || 'серверный исполнитель недоступен';
      }

      showResult(`Серверный runner недоступен (${backendFailure}). Пробую резервный запуск через Wandbox из браузера…`);
      try {
        const result = await runViaBrowserWandbox(payload);
        showResult(formatResult(result, 'Wandbox · резервный браузерный запуск'));
      } catch (browserError) {
        throw new Error(`Серверный runner: ${backendFailure}. Резервный запуск: ${browserError.message || 'не удалось подключиться к Wandbox'}`);
      }
    } catch (error) {
      showResult('Не удалось выполнить код: ' + (error.message || 'неизвестная ошибка'));
    } finally {
      run.disabled = false;
      run.textContent = '▶ Запустить';
    }
  }

  run.addEventListener('click', runCode);
  async function submitConsoleInput(event) {
    event?.preventDefault();
    const value = String(consoleInput?.value || '');
    const activePython = interactivePythonState;
    const activeConsole = interactiveConsoleState;
    const lines = activePython ? activePython.lines : (activeConsole ? activeConsole.lines : readConsoleLines());
    lines.push(value);
    writeConsoleLines(lines);
    saveDraft();
    if (consoleInput) consoleInput.value = '';

    if (activePython) {
      run.disabled = true; run.textContent = 'Выполняется…';
      try { await executeInteractivePython(activePython); }
      catch (error) { showResult('Не удалось продолжить программу: ' + (error.message || 'ошибка')); }
      finally { run.disabled = false; run.textContent = '▶ Запустить'; }
      return;
    }

    if (activeConsole) {
      run.disabled = true; run.textContent = 'Выполняется…';
      try { await executeBufferedInteractive(activeConsole); }
      catch (error) { showResult('Не удалось продолжить программу: ' + (error.message || 'ошибка')); }
      finally { run.disabled = false; run.textContent = '▶ Запустить'; }
      return;
    }

    if (consoleStatus) consoleStatus.textContent = 'Строка добавлена во входные данные. Запустите программу, чтобы передать её в stdin.';
  }
  // One implementation for the standalone Code Lab and embedded student workspaces.
  // The console deliberately uses a div, not a nested form, inside assignment/project forms.
  if (consoleForm && consoleForm.tagName === 'FORM') {
    consoleForm.addEventListener('submit', submitConsoleInput);
  } else {
    consoleSend?.addEventListener('click', submitConsoleInput);
    consoleInput?.addEventListener('keydown', event => {
      if (event.key === 'Enter') {
        event.preventDefault();
        submitConsoleInput(event);
      }
    });
  }
  if (consoleClearInput) consoleClearInput.addEventListener('click', () => {
    interactivePythonState = null;
    interactiveConsoleState = null;
    writeConsoleLines([]);
    if (consoleInput) consoleInput.value = '';
    syncConsoleSessionUi();
    if (consoleStatus) consoleStatus.textContent = 'Ввод очищен. Запустите программу, чтобы начать новый консольный сценарий.';
    saveDraft();
  });
  if (consoleFinish) consoleFinish.addEventListener('click', () => {
    interactivePythonState = null;
    interactiveConsoleState = null;
    syncConsoleSessionUi();
    if (consoleStatus) consoleStatus.textContent = 'Режим ввода завершён. Нажмите «Запустить», чтобы начать новый сценарий, или очистите ввод.';
  });
  if (clear) clear.addEventListener('click', () => showResult(''));
  const saveDraftButton = document.querySelector('#code-save-draft');
  if (saveDraftButton) saveDraftButton.addEventListener('click', async () => {
    saveDraft();
    if (serverSaveTimer) { window.clearTimeout(serverSaveTimer); serverSaveTimer = 0; }
    await saveDraftToServer();
  });
  const parentForm = source.closest('form');
  if (parentForm) parentForm.addEventListener('submit', () => { if (editor) source.value = editor.getValue(); saveDraft(); });
  if (reset) reset.addEventListener('click', () => { setCode(examples[language.value] || ''); saveDraft(); showResult('Пример восстановлен.'); });
  language.addEventListener('change', () => {
    interactivePythonState = null;
    interactiveConsoleState = null;
    syncConsoleSessionUi();
    const draft = loadDraft(language.value);
    setCode(draft !== null ? draft : (examples[language.value] || ''));
    if (editor) { editor.setOption('mode', modeFor(language.value)); editor.refresh(); }
    saveDraft();
    syncGamePreviewButton();
  });
  syncGamePreviewButton();
  if (stdin) stdin.addEventListener('input', saveDraft);
  if (source) source.addEventListener('input', invalidateInteractiveSession);

  // Server-provided assignment draft/submission/starter code takes precedence over an older browser-local copy.
  const serverCode = String(source.value || '').trim();
  const firstDraft = loadDraft(language.value);
  if (!serverCode && firstDraft !== null) source.value = firstDraft;
  try { if (stdin && !stdin.value) stdin.value = localStorage.getItem(savedKey('stdin')) || ''; } catch (_) { /* ignore */ }
  writeConsoleLines(readConsoleLines());
  syncConsoleSessionUi();
  initEditor();
})();
