<div class="page-head"><div><a class="back" href="<?=url('course/'.$courseId)?>">← Курс</a><span class="eyebrow">КОНСТРУКТОР ТЕСТУ</span><h1><?=$quiz?'Редагувати тест':'Новий тест'?></h1><p class="muted">Починайте з <b>2 відповідей</b>. За потреби додавайте ще — правильну відповідь можна змінити в будь-який момент.</p></div></div>
<form method="post" enctype="multipart/form-data" class="stack" id="quiz-form"><input type="hidden" name="csrf" value="<?=csrf()?>">
<div class="card form"><label>Назва<input name="title" value="<?=e($quiz['title']??'')?>" required></label><label>Опис<textarea name="description"><?=e($quiz['description']??'')?></textarea></label></div>
<div class="card form"><div class="section-title"><h3>⚡ Швидкий імпорт запитань</h3></div><p class="muted">Формат: <b>запитання — правильна відповідь | неправильна | неправильна; наступне запитання — відповідь</b>. Кожен рядок або <code>;</code> — окреме запитання. Правильну відповідь позначайте <code>*</code> перед нею; якщо позначки немає, правильною вважається перша відповідь.</p><textarea id="text-import" rows="5" placeholder="Столиця Франції? — *Париж | Лондон | Рим; 2 + 2 = ? — *4 | 3 | 5"></textarea><div class="actions"><button type="button" class="btn ghost" id="import-text">＋ Перетворити на запитання</button><span id="import-status" class="muted"></span></div></div>
<div id="questions" class="stack">
<?php foreach($questions as $i=>$q): ?><div class="card question-editor" data-question>
<div class="section-title"><h3>Питання <?=$i+1?></h3><button type="button" class="btn danger" data-remove-question>🗑 Прибрати</button></div>
<input type="hidden" name="question_id[<?=$i?>]" value="<?=$q['id']?>">
<label>Питання<textarea name="question_text[<?=$i?>]" required><?=e($q['question_text'])?></textarea></label>
<?php if($q['image_path']): ?><img class="editor-image" src="<?=e(asset_url($q['image_path']))?>" alt="">
<?php endif; ?><label>Завантажити зображення/GIF<input type="file" name="question_image_<?=$i?>" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>" accept="image/*"></label><label>URL зображення/GIF<input type="url" name="image_url[<?=$i?>]" value="<?=e(preg_match('~^https?://~i',(string)($q['image_path']??''))?$q['image_path']:'')?>" placeholder="https://..."></label><div class="media-search" data-media-search><button type="button" class="btn ghost small" data-media-open>⌕ Знайти на Wikimedia Commons</button><div class="media-search-panel" hidden><div class="inline-form"><input type="search" data-media-query placeholder="Що шукати?" aria-label="Пошук на Wikimedia Commons"><button type="button" class="btn primary small" data-media-search-button>Знайти</button></div><div class="media-search-results" data-media-results></div><p class="muted">Результати показують зображення Wikimedia Commons разом із даними про ліцензію. Перевірте умови використання перед публікацією.</p></div></div>
<div class="answer-editor" data-answers>
<div class="answer-editor-head"><b>Варіанти відповідей</b><button type="button" class="btn ghost small" data-add-answer>＋ Додати відповідь</button></div>
<?php foreach($q['answers'] as $ai=>$a): ?><div class="answer-line" data-answer>
  <input type="hidden" name="answer_id[<?=$i?>][<?=$ai?>]" value="<?=(int)$a['id']?>">
  <input name="answers[<?=$i?>][<?=$ai?>]" value="<?=e($a['answer_text'])?>" placeholder="Варіант <?=($ai+1)?>">
  <label class="radio"><input type="radio" name="correct[<?=$i?>]" value="<?=$ai?>" <?=$a['is_correct']?'checked':''?>> Правильна відповідь</label>
  <?php if(!empty($a['image_path'])): ?><img class="answer-editor-image" data-answer-image-preview src="<?=e(asset_url($a['image_path']))?>" alt="Зображення відповіді"><?php endif; ?>
  <label class="answer-image-upload">Зображення<input type="file" name="answer_image_<?=$i?>_<?=$ai?>" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>" accept="image/*"></label>
  <input type="url" name="answer_image_url[<?=$i?>][<?=$ai?>]" value="<?=e(preg_match('~^https?://~i',(string)($a['image_path']??''))?$a['image_path']:'')?>" placeholder="URL зображення">
  <input type="hidden" name="answer_image_clear[<?=$i?>][<?=$ai?>]" value="0">
  <button type="button" class="icon-btn" data-remove-answer-image title="Прибрати зображення" <?=empty($a['image_path'])?'hidden':''?>>⌫</button>
  <button type="button" class="icon-btn" data-remove-answer title="Видалити відповідь">×</button>
</div><?php endforeach; ?>
</div><div class="answer-hint">Мінімум 2 заповнені відповіді. Для учня порядок відповідей можна перемішувати.</div>
</div><?php endforeach; ?></div>
<div class="actions"><button type="button" class="btn ghost" id="add-question">＋ Додати питання</button><span id="autosave-status" class="muted" aria-live="polite"></span><button class="btn primary">💾 Зберегти тест</button></div></form>

<script>
(() => {
  let qi = <?=max(count($questions),0)?>;
  const questions = document.getElementById('questions');

  function answerHtml(qi, ai, text='', correct=false, answerId=0, imageUrl=''){
    const preview=imageUrl?`<img class="answer-editor-image" data-answer-image-preview src="${escapeHtml(imageUrl)}" alt="Зображення відповіді">`:'';
    return `<div class="answer-line" data-answer>
      <input type="hidden" name="answer_id[${qi}][${ai}]" value="${Number(answerId)||0}">
      <input name="answers[${qi}][${ai}]" value="${escapeHtml(text)}" placeholder="Варіант ${ai+1}">
      <label class="radio"><input type="radio" name="correct[${qi}]" value="${ai}" ${correct?'checked':''}> Правильна відповідь</label>
      ${preview}<label class="answer-image-upload">Зображення<input type="file" name="answer_image_${qi}_${ai}" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>" accept="image/*"></label>
      <input type="url" name="answer_image_url[${qi}][${ai}]" value="" placeholder="URL зображення">
      <input type="hidden" name="answer_image_clear[${qi}][${ai}]" value="0">
      <button type="button" class="icon-btn" data-remove-answer-image title="Прибрати зображення" ${imageUrl?'':'hidden'}>⌫</button>
      <button type="button" class="icon-btn" data-remove-answer title="Видалити відповідь">×</button>
    </div>`;
  }
  function escapeHtml(s){return String(s).replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[c]));}
  function renumber(){
    [...questions.querySelectorAll('[data-question]')].forEach((q,n)=>q.querySelector('h3').textContent=`Питання ${n+1}`);
  }
  function addQuestion(){
    const i=qi++;
    const d=document.createElement('div'); d.className='card question-editor question-new'; d.dataset.question='';
    d.innerHTML=`<div class="section-title"><h3>Питання</h3><button type="button" class="btn danger" data-remove-question>🗑 Прибрати</button></div>
      <input type="hidden" name="question_id[${i}]" value="0"><label>Питання<textarea name="question_text[${i}]" required></textarea></label>
      <label>Завантажити зображення/GIF<input type="file" name="question_image_${i}" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>" accept="image/*"></label><label>URL зображення/GIF<input type="url" name="image_url[${i}]" placeholder="https://..."></label><div class="media-search" data-media-search><button type="button" class="btn ghost small" data-media-open>⌕ Знайти на Wikimedia Commons</button><div class="media-search-panel" hidden><div class="inline-form"><input type="search" data-media-query placeholder="Що шукати?" aria-label="Пошук на Wikimedia Commons"><button type="button" class="btn primary small" data-media-search-button>Знайти</button></div><div class="media-search-results" data-media-results></div><p class="muted">Результати показують зображення Wikimedia Commons разом із даними про ліцензію. Перевірте умови використання перед публікацією.</p></div></div>
      <div class="answer-editor" data-answers><div class="answer-editor-head"><b>Варіанти відповідей</b><button type="button" class="btn ghost small" data-add-answer>＋ Додати відповідь</button></div>
      ${answerHtml(i,0,'',true)}${answerHtml(i,1,'',false)}</div><div class="answer-hint">Мінімум 2 заповнені відповіді.</div>`;
    questions.appendChild(d); renumber(); d.querySelector('textarea').focus();
  }
  function addAnswer(box){
    const q=box.closest('[data-question]');
    const hidden=q.querySelector('input[name^="question_id"]');
    const qiMatch=hidden.name.match(/\[(\d+)\]/); const qid=qiMatch?qiMatch[1]:0;
    const used=[...box.querySelectorAll('[data-answer] input[name^="answers["]')].map(x=>x.name.match(/\[(\d+)\]$/)?.[1]).filter(Boolean).map(Number);
    const ai=used.length?Math.max(...used)+1:0;
    box.insertAdjacentHTML('beforeend',answerHtml(qid,ai));
    box.lastElementChild?.querySelector('input:not([type=radio])')?.focus();
  }
  function removeAnswer(row){
    const box=row.closest('[data-answers]');
    const rows=box.querySelectorAll('[data-answer]');
    if(rows.length<=2){row.animate([{transform:'translateX(0)'},{transform:'translateX(-5px)'},{transform:'translateX(5px)'},{transform:'translateX(0)'}],{duration:220});return;}
    const radio=row.querySelector('input[type=radio]'); const was=radio?.checked;
    row.classList.add('answer-removing');
    setTimeout(()=>{row.remove(); if(was){const first=box.querySelector('[data-answer] input[type=radio]'); if(first) first.checked=true;} scheduleAutosave(250);},180);
  }
  questions.addEventListener('click',e=>{
    if(e.target.closest('[data-remove-answer-image]')){
      const row=e.target.closest('[data-answer]');const preview=row?.querySelector('[data-answer-image-preview]');if(preview)preview.remove();
      const url=row?.querySelector('input[name^="answer_image_url["]');if(url)url.value='';
      const clear=row?.querySelector('input[name^="answer_image_clear["]');if(clear)clear.value='1';
      e.target.closest('[data-remove-answer-image]').hidden=true;scheduleAutosave(200);
    }
    if(e.target.closest('[data-add-answer]')) addAnswer(e.target.closest('[data-answers]'));
    if(e.target.closest('[data-remove-answer]')) removeAnswer(e.target.closest('[data-remove-answer]').closest('[data-answer]'));
    if(e.target.closest('[data-remove-question]')){
      const q=e.target.closest('[data-question]'); q.classList.add('question-removing'); setTimeout(()=>{q.remove();renumber();scheduleAutosave(250);},180);
    }
  });

  const importText = document.getElementById('text-import');
  const importButton = document.getElementById('import-text');
  const importStatus = document.getElementById('import-status');
  function parseImportedQuestion(part){
    const separator=/\s+[-‐‑‒–—―−]\s+/u;
    const matches=[...part.matchAll(new RegExp(separator.source,'gu'))];
    let match=matches.length?matches[matches.length-1]:null;
    if(!match){
      const index=part.search(/[-‐‑‒–—―−]/u);
      if(index<=0)return null;
      match={index,0:part[index],length:1};
    }
    const question=part.slice(0,match.index).trim();
    const rawAnswers=part.slice(match.index+match[0].length).trim();
    if(!question||!rawAnswers)return null;
    const answerParts=rawAnswers.split('|').map(x=>x.trim()).filter(Boolean);
    let correctIndex=answerParts.findIndex(x=>/^\*/.test(x));
    const answers=answerParts.map(x=>x.replace(/^\*\s*/, '').trim()).filter(Boolean);
    if(!answers.length)return null;
    if(correctIndex<0)correctIndex=0;
    // Correct the index if empty entries were removed before the marked answer.
    const marked=answerParts.findIndex(x=>/^\*/.test(x));
    if(marked>=0)correctIndex=answerParts.slice(0,marked).filter(x=>x.replace(/^\*\s*/,'').trim()).length;
    return {question, answers, correctIndex};
  }
  function importQuestionsFromText(){
    const raw = (importText?.value || '').trim();
    if(!raw){ if(importStatus) importStatus.textContent='Вставте текст для імпорту.'; return; }
    const parts = raw.split(/[;\n]+/).map(x=>x.trim()).filter(Boolean);
    const parsed=[]; let skipped=0;
    parts.forEach(part=>{
      const item=parseImportedQuestion(part);
      if(!item){skipped++;return;}
      parsed.push(item);
    });
    if(!parsed.length){ if(importStatus) importStatus.textContent='Не знайдено запитань у форматі «запитання — відповідь». Перевірте роздільники.'; return; }
    let added=0;
    parsed.forEach(item=>{
      const i=qi++;
      const options=item.answers.slice(0,10);
      const optionHtml=options.map((a,ai)=>answerHtml(i,ai,a,ai===item.correctIndex)).join('');
      const blanks=Math.max(0,2-options.length);
      const d=document.createElement('div'); d.className='card question-editor question-new'; d.dataset.question='';
      d.innerHTML=`<div class="section-title"><h3>Питання</h3><button type="button" class="btn danger" data-remove-question>🗑 Прибрати</button></div>
        <input type="hidden" name="question_id[${i}]" value="0"><label>Питання<textarea name="question_text[${i}]" required></textarea></label>
        <label>Завантажити зображення/GIF<input type="file" name="question_image_${i}" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>" accept="image/*"></label><label>URL зображення/GIF<input type="url" name="image_url[${i}]" placeholder="https://..."></label><div class="media-search" data-media-search><button type="button" class="btn ghost small" data-media-open>⌕ Знайти на Wikimedia Commons</button><div class="media-search-panel" hidden><div class="inline-form"><input type="search" data-media-query placeholder="Що шукати?" aria-label="Пошук зображення"><button type="button" class="btn primary small" data-media-search-button>Знайти</button></div><div class="media-search-results" data-media-results></div><p class="muted">Результати показують зображення Wikimedia Commons разом із даними про ліцензію. Перевірте умови використання перед публікацією.</p></div></div>
        <div class="answer-editor" data-answers><div class="answer-editor-head"><b>Варіанти відповідей</b><button type="button" class="btn ghost small" data-add-answer>＋ Додати відповідь</button></div>
        ${optionHtml}${Array.from({length:blanks},(_,k)=>answerHtml(i,options.length+k,'',false)).join('')}</div><div class="answer-hint">Позначте правильну відповідь перемикачем. Можна додавати варіанти кнопкою «Додати відповідь».</div>`;
      questions.appendChild(d);
      d.querySelector('textarea').value=item.question;
      added++;
    });
    renumber();
    if(importStatus) importStatus.textContent=`Додано запитань: ${added}${skipped ? ` · Пропущено рядків: ${skipped}` : ''}. Перевірте правильні відповіді перед збереженням.`;
    if(added){ importText.value=''; scheduleAutosave(300); }
  }
  importButton?.addEventListener('click', importQuestionsFromText);

  document.getElementById('add-question').addEventListener('click',addQuestion);
  document.getElementById('quiz-form').addEventListener('submit',e=>{
    let bad=false;
    questions.querySelectorAll('[data-question]').forEach(q=>{
      const filled=[...q.querySelectorAll('[data-answer] input:not([type=radio])')].filter(x=>x.value.trim()).length;
      if(filled<2){bad=true;q.classList.add('validation-shake');setTimeout(()=>q.classList.remove('validation-shake'),350);}
    });
    if(bad){e.preventDefault();alert('У кожному питанні має бути щонайменше 2 заповнені відповіді.');}
  });
  const form = document.getElementById('quiz-form');
  const titleInput = form.querySelector('input[name="title"]');
  const autosaveStatus = document.getElementById('autosave-status');
  let autosaveTimer = null;
  let autosaveBusy = false;
  let autosavePending = false;
  let autosavedQuizId = <?= (int)($quiz['id']??0) ?>;
  const quizFormSignature=()=>{const fd=new FormData(form),rows=[];fd.forEach((value,key)=>{if(value instanceof File)return;if(/^(csrf|course_id|quiz_id|autosave)$/i.test(key)||/(^|[_\[])id(?:\]|\[|$)/i.test(key))return;rows.push([key,String(value)]);});return JSON.stringify(rows);};
  let lastQuizSignature=autosavedQuizId>0?quizFormSignature():'';

  function setAutosaveStatus(text){
    if (autosaveStatus) autosaveStatus.textContent = text;
  }

  function buildAutosaveData(){
    const fd = new FormData(form);
    // Images are uploaded only with the explicit final Save request. The periodic
    // autosave endpoint persists text and answer IDs, but deliberately does not
    // accept multipart image payloads.
    form.querySelectorAll('input[type="file"]').forEach(input=>{ if(input.name) fd.delete(input.name); });
    fd.append('course_id', '<?= (int)$courseId ?>');
    fd.append('quiz_id', String(autosavedQuizId || <?= (int)($quiz['id']??0) ?>));
    fd.append('autosave', '1');
    return fd;
  }

  async function autosave(){
    const title = titleInput?.value.trim() || '';
    if (!title) {
      setAutosaveStatus('');
      return false;
    }
    const sentSignature=quizFormSignature();
    if(autosavedQuizId>0&&sentSignature===lastQuizSignature)return true;
    if (autosaveBusy) {
      autosavePending = true;
      return false;
    }

    autosaveBusy = true;
    autosavePending = false;
    setAutosaveStatus('Сохраняем…');

    try {
      const questionRows = [...questions.querySelectorAll('[data-question]')];
      const controller=new AbortController(),timeout=window.setTimeout(()=>controller.abort(),18000);
      let response,data;try{response = await fetch('<?=url('quiz-autosave')?>', {
        method: 'POST', body: buildAutosaveData(), credentials: 'same-origin',
        headers: {'X-Requested-With':'XMLHttpRequest'}, signal:controller.signal
      });data=await response.json().catch(()=>({}));}finally{window.clearTimeout(timeout);}
      if (!response.ok || !data.ok) throw new Error(data.error || ('HTTP '+response.status));

      // The server returns stable question IDs, preventing duplicate INSERTs on later autosaves.
      if (data.question_ids && typeof data.question_ids === 'object') {
        const rowsByIndex = new Map();
        questionRows.forEach(row => {
          const hidden = row.querySelector('input[name^="question_id["]');
          const match = hidden?.name.match(/^question_id\[(\d+)\]$/);
          if (match) rowsByIndex.set(Number(match[1]), { row, hidden });
        });
        Object.entries(data.question_ids).forEach(([index, id]) => {
          const entry = rowsByIndex.get(Number(index));
          if (entry?.row.isConnected && Number(id) > 0) entry.hidden.value = String(Number(id));
        });
      }
      if (data.answer_ids && typeof data.answer_ids === 'object') {
        Object.entries(data.answer_ids).forEach(([questionIndex, answers]) => {
          Object.entries(answers || {}).forEach(([answerIndex, answerId]) => {
            const hidden=form.querySelector(`[name="answer_id[${questionIndex}][${answerIndex}]"]`);
            if(hidden && Number(answerId)>0) hidden.value=String(Number(answerId));
          });
        });
      }
      autosavedQuizId = Number(data.quiz_id || autosavedQuizId);
      if (autosavedQuizId && location.pathname.indexOf('/quiz-edit/') === -1) {
        const editUrl = '<?=url('quiz-edit')?>/' + autosavedQuizId;
        if (history.replaceState) history.replaceState({}, '', editUrl);
      }
      lastQuizSignature=sentSignature;
      setAutosaveStatus('✓ Автосохранено ' + (data.saved_at || ''));
      // If a local image was selected before the question became complete,
      // retry it as soon as autosave has assigned a persistent question ID.
      window.setTimeout(retryPendingQuestionImages, 0);
      window.setTimeout(retryPendingAnswerImages, 0);
      return true;
    } catch (err) {
      console.warn('QuizSpace quiz autosave:',err);
      setAutosaveStatus(err.name==='AbortError'?'⚠ Сервер довго не відповідає; зміни не підтверджені':'⚠ Не удалось автосохранити текст і відповіді');
      return false;
    } finally {
      autosaveBusy = false;
      if (autosavePending || quizFormSignature()!==lastQuizSignature) {
        autosavePending = false;
        scheduleAutosave(650);
      }
    }
  }

  function scheduleAutosave(delay=1500){
    clearTimeout(autosaveTimer);
    if (!(titleInput?.value.trim())) {
      setAutosaveStatus('');
      return;
    }
    setAutosaveStatus('Есть несохранённые изменения…');
    autosaveTimer = setTimeout(autosave, delay);
  }

  form.addEventListener('input', e=>{
    if (e.target.name === 'title' || e.target.name === 'description' ||
        e.target.matches('textarea[name^="question_text"], input[name^="answers["], input[name^="answer_image_url["]')) {
      scheduleAutosave();
    }
  });
  form.addEventListener('change', e=>{
    if (e.target.name === 'title' || e.target.name === 'description' ||
        e.target.type === 'radio' || e.target.name.startsWith('answers[') || e.target.name.startsWith('answer_image_url[')) {
      scheduleAutosave();
    }
  });
  document.getElementById('add-question').addEventListener('click', ()=>scheduleAutosave(1200));

  // Upload question images immediately after the question has a persistent DB ID.
  // This avoids relying on the final whole-form submit and prevents the periodic
  // text autosave from silently dropping a selected File object.
  const activeImageUploads = new WeakMap();
  const waitTick = () => new Promise(resolve => window.setTimeout(resolve, 60));
  async function flushQuizAutosave(){
    clearTimeout(autosaveTimer);
    const started=Date.now();
    while(autosaveBusy && Date.now()-started<19000) await waitTick();
    if(autosaveBusy)throw new Error('Сохранение зависло дольше 19 секунд. Обновите страницу после проверки сети.');
    const ok = await autosave();
    if(!ok)throw new Error('Не вдалося підтвердити збереження запитань і відповідей.');
    const waitStarted=Date.now();while(autosaveBusy&&Date.now()-waitStarted<19000)await waitTick();
    if(autosaveBusy)throw new Error('Сохранение не завершилось вовремя.');
    return true;
  }
  function showImageUploadError(input, message){
    const label=input.closest('label');
    let preview=label?.nextElementSibling;
    if(!preview || !preview.classList.contains('qs-upload-preview')){
      preview=document.createElement('div');preview.className='qs-upload-preview';label?.insertAdjacentElement('afterend',preview);
    }
    preview.hidden=false;
    let caption=preview.querySelector('.qs-upload-preview__caption');
    if(!caption){caption=document.createElement('span');caption.className='qs-upload-preview__caption';preview.appendChild(caption);}
    caption.classList.add('is-error');caption.textContent=message;
    setAutosaveStatus('⚠ '+message);
  }
  async function sendQuizImageUpload(endpoint, body){
    const controller=new AbortController(),timeout=window.setTimeout(()=>controller.abort(),45000);
    let response,data;
    try{
      response=await fetch(endpoint,{method:'POST',body,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},signal:controller.signal});
      data=await response.json().catch(()=>({}));
      if(response.status===419&&data.csrf){const token=form.querySelector('input[name="csrf"]');if(token)token.value=String(data.csrf);body.set('csrf',String(data.csrf));response=await fetch(endpoint,{method:'POST',body,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},signal:controller.signal});data=await response.json().catch(()=>({}));}
      return {response,data};
    }catch(error){if(error.name==='AbortError')throw new Error('Сервер не завершив завантаження за 45 секунд. Перевірте з’єднання та спробуйте зменшити файл.');throw error;}
    finally{window.clearTimeout(timeout);}
  }
  async function uploadQuestionImage(input){
    if(!(input instanceof HTMLInputElement) || !input.files?.[0]) return false;
    const activeUpload = activeImageUploads.get(input);
    if (activeUpload) return activeUpload;
    const match=String(input.name||'').match(/^question_image_(\d+)$/);
    if(!match) return false;
    const index=Number(match[1]), file=input.files[0], row=input.closest('[data-question]');
    const hidden=row?.querySelector(`input[name="question_id[${index}]"]`);
    if(!row || !hidden) return false;
    const maxFileBytes=Math.max(1,Number(input.dataset.maxBytes)||8*1024*1024);
    if(file.size<1 || file.size>maxFileBytes){showImageUploadError(input,`Оберіть зображення розміром до ${(maxFileBytes/1048576).toFixed(2)} МБ за лімітами хостингу.`);return false;}
    if(!/^image\/(jpeg|png|webp|gif)$/i.test(String(file.type||'')) && !/\.(jpe?g|png|webp|gif)$/i.test(file.name)){
      showImageUploadError(input,/\.(heic|heif)$/i.test(file.name)||/^image\/(heic|heif)$/i.test(String(file.type||''))?'HEIC/HEIF поки не підтримуються. Збережіть фото як JPG або PNG.':'Підтримуються JPG, JPEG, PNG, WEBP і GIF.');return false;
    }
    const uploadTask = (async()=>{
    input.disabled=true;
    try{
      if(!autosavedQuizId){
        const title=titleInput?.value.trim()||'';
        if(!title) throw new Error('Спочатку введіть назву тесту.');
      }
      const saved=await flushQuizAutosave();
      const questionId=Number(hidden.value||0);
      if(!saved || !autosavedQuizId || questionId<1){
        input.dataset.qsImageUploadPending='1';
        throw new Error('Заповніть текст питання та щонайменше дві відповіді, позначте правильну й дочекайтеся автозбереження. Після цього зображення завантажиться автоматично.');
      }
      const csrfValue=form.querySelector('input[name="csrf"]')?.value||'';
      const body=new FormData();body.append('csrf',csrfValue);body.append('question_id',String(questionId));body.append('image',file,file.name);
      const endpoint='<?=url('quiz-image-upload')?>/'+encodeURIComponent(String(autosavedQuizId));
      const {response,data}=await sendQuizImageUpload(endpoint,body);
      if(!response.ok || !data.ok) throw new Error(data.error||`Не вдалося завантажити зображення (HTTP ${response.status}).`);
        const urlField=form.querySelector(`[name="image_url[${index}]"]`);if(urlField){urlField.value='';urlField.dispatchEvent(new Event('input',{bubbles:true}));}
      let image=row.querySelector(`[data-quiz-image-preview="${index}"]`);
      if(!image){image=document.createElement('img');image.className='editor-image';image.dataset.quizImagePreview=String(index);image.alt='Зображення питання';const uploadLabel=input.closest('label');uploadLabel?.insertAdjacentElement('beforebegin',image);}
      image.src=data.url||data.path;image.hidden=false;
      const localPreview=input.closest('label')?.nextElementSibling;
      if(localPreview?.classList.contains('qs-upload-preview')){if(localPreview._objectUrl)URL.revokeObjectURL(localPreview._objectUrl);localPreview.remove();}
      input.value='';delete input.dataset.qsImageUploadPending;
      setAutosaveStatus('✓ Зображення збережено в питанні');
      return true;
    }catch(error){
      showImageUploadError(input,error.message||'Не вдалося завантажити зображення.');
      return false;
    }finally{input.disabled=false;}
    })();
    activeImageUploads.set(input, uploadTask);
    try { return await uploadTask; } finally { if (activeImageUploads.get(input) === uploadTask) activeImageUploads.delete(input); }
  }
  async function uploadAnswerImage(input){
    if(!(input instanceof HTMLInputElement) || !input.files?.[0]) return false;
    const activeUpload=activeImageUploads.get(input);if(activeUpload)return activeUpload;
    const match=String(input.name||'').match(/^answer_image_(\d+)_(\d+)$/);if(!match)return false;
    const questionIndex=Number(match[1]),answerIndex=Number(match[2]),file=input.files[0],row=input.closest('[data-answer]');
    const questionRow=input.closest('[data-question]');const questionHidden=questionRow?.querySelector(`input[name="question_id[${questionIndex}]"]`);
    const answerHidden=row?.querySelector(`input[name="answer_id[${questionIndex}][${answerIndex}]"]`);
    const maxFileBytes=Math.max(1,Number(input.dataset.maxBytes)||8*1024*1024);
    if(file.size<1||file.size>maxFileBytes){showImageUploadError(input,`Оберіть зображення розміром до ${(maxFileBytes/1048576).toFixed(2)} МБ.`);return false;}
    if(!/^image\/(jpeg|png|webp|gif)$/i.test(String(file.type||''))&&!/\.(jpe?g|png|webp|gif)$/i.test(file.name)){showImageUploadError(input,'Підтримуються JPG, JPEG, PNG, WEBP і GIF.');return false;}
    const task=(async()=>{
      input.disabled=true;
      try{
        const saved=await flushQuizAutosave();
        const questionId=Number(questionHidden?.value||0),answerId=Number(answerHidden?.value||0);
        if(!saved||!autosavedQuizId||questionId<1||answerId<1){input.dataset.qsAnswerImagePending='1';throw new Error('Заповніть питання та щонайменше дві відповіді, позначте правильну й дочекайтеся автозбереження.');}
        const body=new FormData();body.append('csrf',form.querySelector('input[name="csrf"]')?.value||'');body.append('question_id',String(questionId));body.append('answer_id',String(answerId));body.append('image',file,file.name);
        const endpoint='<?=url('quiz-answer-image-upload')?>/'+encodeURIComponent(String(autosavedQuizId));
        const {response,data}=await sendQuizImageUpload(endpoint,body);if(!response.ok||!data.ok)throw new Error(data.error||`Не вдалося завантажити зображення (HTTP ${response.status}).`);
        let image=row.querySelector('[data-answer-image-preview]');if(!image){image=document.createElement('img');image.className='answer-editor-image';image.dataset.answerImagePreview='';image.alt='Зображення відповіді';input.closest('label')?.insertAdjacentElement('beforebegin',image);}image.src=data.url||data.path;
        const url=row.querySelector('input[name^="answer_image_url["]');if(url){url.value='';url.dispatchEvent(new Event('input',{bubbles:true}));}const clear=row.querySelector('input[name^="answer_image_clear["]');if(clear)clear.value='0';const remove=row.querySelector('[data-remove-answer-image]');if(remove)remove.hidden=false;
        const localPreview=input.closest('label')?.nextElementSibling;if(localPreview?.classList.contains('qs-upload-preview')){if(localPreview._objectUrl)URL.revokeObjectURL(localPreview._objectUrl);localPreview.remove();}
        input.value='';delete input.dataset.qsAnswerImagePending;setAutosaveStatus('✓ Зображення збережено у варіанті відповіді');return true;
      }catch(error){showImageUploadError(input,error.message||'Не вдалося завантажити зображення.');return false;}
      finally{input.disabled=false;}
    })();activeImageUploads.set(input,task);try{return await task;}finally{if(activeImageUploads.get(input)===task)activeImageUploads.delete(input);}
  }
  function retryPendingAnswerImages(){
    form.querySelectorAll('input[type="file"][data-qs-answer-image-pending="1"]').forEach(input=>{const row=input.closest('[data-answer]');const idField=row?.querySelector('input[name^="answer_id["]');if(Number(idField?.value||0)>0)uploadAnswerImage(input);});
  }

  function retryPendingQuestionImages(){
    form.querySelectorAll('input[type="file"][data-qs-image-upload-pending="1"]').forEach(input=>{
      const match=input.name.match(/^question_image_(\d+)$/),row=input.closest('[data-question]');
      const hidden=match&&row?.querySelector(`input[name="question_id[${Number(match[1])}]"]`);
      if(hidden && Number(hidden.value)>0) uploadQuestionImage(input);
    });
  }
  form.addEventListener('change',event=>{
    const input=event.target;
    if(input instanceof HTMLInputElement && input.type==='file' && /^question_image_\d+$/.test(input.name)) uploadQuestionImage(input);
    if(input instanceof HTMLInputElement && input.type==='file' && /^answer_image_\d+_\d+$/.test(input.name)) uploadAnswerImage(input);
  });
  let resubmittingAfterImageUpload=false;
  form.addEventListener('submit',async event=>{
    if(resubmittingAfterImageUpload || event.defaultPrevented) return;
    const pending=[...form.querySelectorAll('input[type="file"][name^="question_image_"], input[type="file"][name^="answer_image_"]')].filter(input=>input.files?.length);
    if(!pending.length) return;
    event.preventDefault();
    const submitter=event.submitter;
    const results=await Promise.all(pending.map(input=>input.name.startsWith('question_image_')?uploadQuestionImage(input):uploadAnswerImage(input))); 
    if(results.every(Boolean)){
      resubmittingAfterImageUpload=true;
      if(typeof form.requestSubmit==='function') form.requestSubmit(submitter||undefined); else form.submit();
    }
  });

  if(!questions.querySelector('[data-question]')) addQuestion();
  if (titleInput?.value.trim()) {
    setAutosaveStatus('Автосохранение включено');
  }
})();
</script>
