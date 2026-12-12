(() => {
  'use strict';
  const VERSION = 'v314.0.8';
  const BASE = `https://cdn.jsdelivr.net/pyodide/${VERSION}/full/`;
  const PYPI_NAMES = { PIL: 'pillow', cv2: 'opencv-python', sklearn: 'scikit-learn', yaml: 'PyYAML', bs4: 'beautifulsoup4', dateutil: 'python-dateutil', Crypto: 'pycryptodome' };
  let runtimePromise = null;
  let runQueue = Promise.resolve();

  function importsFrom(source) {
    const found = new Set();
    const clean = String(source || '').replace(/#[^\n]*/g, '');
    for (const line of clean.split(/\r?\n/)) {
      const from = line.match(/^\s*from\s+([A-Za-z_][\w.]*)\s+import\b/);
      if (from) {
        const name = from[1].split('.')[0];
        found.add(name);
        continue;
      }
      const imp = line.match(/^\s*import\s+(.+)$/);
      if (!imp) continue;
      for (const part of imp[1].split(',')) {
        const name = part.trim().split(/\s+as\s+/i)[0].trim().split('.')[0];
        if (/^[A-Za-z_][\w]*$/.test(name)) found.add(name);
      }
    }
    return [...found];
  }

  function needsBrowserRuntime(source) {
    const text = String(source || '');
    if (importsFrom(text).length > 0) return true;
    return /\b(?:plt|pyplot|pylab)\s*\.\s*(?:plot|show|figure|subplots|scatter|bar|hist|imshow|contour|savefig|xlabel|ylabel|title|legend|grid|pie|boxplot|stem)\s*\(/i.test(text) || /\bmatplotlib\s*\.\s*use\s*\(/i.test(text);
  }

  function loadRuntime() {
    if (!runtimePromise) {
      runtimePromise = (async () => {
        if (typeof window.loadPyodide !== 'function') {
          await new Promise((resolve, reject) => {
            let script = document.querySelector('script[data-quizspace-pyodide]');
            if (!script) {
              script = document.createElement('script');
              script.src = BASE + 'pyodide.js';
              script.async = true;
              script.dataset.quizspacePyodide = '1';
              script.onload = resolve;
              script.onerror = () => reject(new Error('Не удалось загрузить Pyodide. Проверьте CDN, интернет-соединение и блокировщики.'));
              document.head.appendChild(script);
            } else if (typeof window.loadPyodide === 'function') resolve();
            else {
              script.addEventListener('load', resolve, { once: true });
              script.addEventListener('error', () => reject(new Error('Не удалось загрузить Pyodide с CDN.')), { once: true });
            }
          });
        }
        if (typeof window.loadPyodide !== 'function') throw new Error('Загрузчик Pyodide не найден.');
        return window.loadPyodide({ indexURL: BASE });
      })().catch(error => { runtimePromise = null; throw error; });
    }
    return runtimePromise;
  }

  async function installMissingPackage(pyodide, moduleName) {
    const packageName = PYPI_NAMES[moduleName] || moduleName.replace(/_/g, '-');
    await pyodide.loadPackage('micropip');
    pyodide.globals.set('__quizspace_pypi_package', packageName);
    try {
      await pyodide.runPythonAsync("import micropip as _qs_micropip\nawait _qs_micropip.install(__quizspace_pypi_package)");
    } finally {
      pyodide.globals.delete('__quizspace_pypi_package');
    }
  }

  async function execute(source, stdin = '', triedPypiFallback = false) {
    const modules = importsFrom(source);
    const pyodide = await loadRuntime();
    // Pyodide's own import scanner resolves the exact package names and dependencies
    // from its version-matched package index. This avoids package-name alias mistakes.
    try { await pyodide.loadPackagesFromImports(String(source || '')); }
    catch (error) {
      // Let Python produce its normal ModuleNotFoundError below; this also enables
      // the PyPI fallback for pure Python packages absent from the Pyodide lockfile.
      if (!/not found|could not find|package/i.test(String(error && error.message))) throw error;
    }
    pyodide.globals.set('__quizspace_source', String(source || ''));
    pyodide.globals.set('__quizspace_stdin', String(stdin || ''));
    const hasMatplotlib = modules.includes('matplotlib') || /\b(?:pyplot|pylab)\b|\bplt\s*\./i.test(String(source || ''));
    if (hasMatplotlib && !modules.includes('matplotlib')) modules.push('matplotlib');
    pyodide.globals.set('__quizspace_has_mpl', hasMatplotlib);

    const wrapper = String.raw`
import sys, io, contextlib, traceback, json, base64
_qs_out = io.StringIO()
_qs_err = io.StringIO()
_qs_figures = {}
_qs_figure_refs = {}
_qs_globals = {'__name__': '__main__'}
_qs_exit_code = 0
_qs_has_mpl = bool(__quizspace_has_mpl)
_qs_plt = None

if _qs_has_mpl:
    import matplotlib as _qs_matplotlib
    # Pyodide 0.28+ ships a patched WebAgg backend by default. Keep that
    # supported browser backend instead of forcing desktop Agg in WebAssembly.
    try:
        _qs_matplotlib.use('webagg', force=True)
    except Exception:
        # Retain the Pyodide-provided default if this Matplotlib build chooses it.
        pass
    import matplotlib.pyplot as _qs_plt
    _qs_plt.ioff()

def _qs_capture_figures():
    if _qs_plt is None:
        return
    from io import BytesIO as _QSBytesIO
    for _qs_number in list(_qs_plt.get_fignums()):
        try:
            _qs_figure = _qs_plt.figure(_qs_number)
            _qs_identity = id(_qs_figure)
            # Keep a strong reference so Python cannot reuse this id for a later figure.
            _qs_figure_refs[_qs_identity] = _qs_figure
            _qs_buffer = _QSBytesIO()
            _qs_figure.savefig(_qs_buffer, format='png', dpi=135, bbox_inches='tight', facecolor='white')
            _qs_png = _qs_buffer.getvalue()
            if _qs_png.startswith(b'\x89PNG\r\n\x1a\n'):
                _qs_figures[_qs_identity] = base64.b64encode(_qs_png).decode('ascii')
        except Exception:
            traceback.print_exc(file=_qs_err)

if _qs_plt is not None:
    _qs_original_close = _qs_plt.close
    def _qs_show(*args, **kwargs):
        _qs_capture_figures()
    def _qs_close(*args, **kwargs):
        _qs_capture_figures()
        return _qs_original_close(*args, **kwargs)
    # Capture when students call show() or close(), plus once after execution.
    # This makes the console robust whether or not plt.show() was written.
    _qs_plt.show = _qs_show
    _qs_plt.close = _qs_close

try:
    sys.stdin = io.StringIO(__quizspace_stdin)
    with contextlib.redirect_stdout(_qs_out), contextlib.redirect_stderr(_qs_err):
        exec(compile(__quizspace_source, '<quizspace>', 'exec'), _qs_globals)
except BaseException:
    _qs_exit_code = 1
    traceback.print_exc(file=_qs_err)
finally:
    if _qs_plt is not None:
        _qs_capture_figures()
        for _qs_number in list(_qs_plt.get_fignums()):
            try: _qs_plt.close(_qs_number)
            except Exception: pass

__quizspace_result_json = json.dumps({
    'stdout': _qs_out.getvalue(),
    'stderr': _qs_err.getvalue(),
    'code': _qs_exit_code,
    'plots': list(_qs_figures.values())
})
`;

    await pyodide.runPythonAsync(wrapper);
    const encoded = pyodide.globals.get('__quizspace_result_json');
    const raw = encoded && typeof encoded.toString === 'function' ? encoded.toString() : String(encoded || '{}');
    try { if (encoded && typeof encoded.destroy === 'function') encoded.destroy(); } catch (_) {}
    pyodide.globals.delete('__quizspace_source');
    pyodide.globals.delete('__quizspace_stdin');
    pyodide.globals.delete('__quizspace_has_mpl');
    pyodide.globals.delete('__quizspace_result_json');
    const result = JSON.parse(raw);
    const missingModule = String(result.stderr || '').match(/No module named ['\"]([^'\"]+)['\"]/);
    if (!triedPypiFallback && result.code !== 0 && missingModule && /^[A-Za-z_][\w]*$/.test(missingModule[1])) {
      try {
        await installMissingPackage(pyodide, missingModule[1]);
        return execute(source, stdin, true);
      } catch (error) {
        result.stderr += `\n\nQuizSpace: пакет «${missingModule[1]}» отсутствует в Pyodide и не установился через PyPI. В браузере работают пакеты Pyodide и совместимые pure-Python/WASM wheels; пакеты, требующие обычные системные бинарные библиотеки, не поддерживаются.\n${error.message || error}`;
      }
    }
    return {
      stdout: result.stdout || '', stderr: result.stderr || '',
      code: Number(result.code || 0), plots: Array.isArray(result.plots) ? result.plots : [],
      packages: modules
    };
  }

  // Serialize executions: Pyodide shares one interpreter for this page.
  function run(source, stdin = '') {
    const task = runQueue.then(() => execute(source, stdin));
    runQueue = task.catch(() => undefined);
    return task;
  }

  window.QuizSpacePythonRunner = { run, needsBrowserRuntime, importsFrom, version: VERSION };
})();
