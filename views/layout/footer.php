</main>
<?php if ($isPublicHome ?? false): ?>
<footer class="qs-landing-footer">
  <span><strong>QuizSpace</strong> · навчальна платформа</span>
  <a href="mailto:quizspace42@gmail.com">Підтримка: quizspace42@gmail.com</a>
</footer>
<?php else: ?>
<footer>QuizSpace · навчальна платформа</footer>
<footer>Підтримка: quizspace42@gmail.com</footer>
<?php endif; ?>
<div class="confirm-modal" id="confirm-modal" aria-hidden="true"><div class="confirm-backdrop" data-confirm-cancel></div><div class="confirm-box" role="dialog" aria-modal="true" aria-labelledby="confirm-title"><div class="confirm-icon">!</div><h3 id="confirm-title">Підтвердити видалення?</h3><p id="confirm-text">Цю дію не можна скасувати.</p><div class="actions"><button type="button" class="btn ghost" data-confirm-cancel>Скасувати</button><button type="button" class="btn danger" id="confirm-ok">Видалити</button></div></div></div>
<script defer src="<?=e(base_url().'/public/js/layout-footer.js?v=20261208-03')?>"></script>
<script>
/* Universal server-side auto-create + auto-save for every builder mode.
 * Quiz and QA have their own dedicated autosave implementations and are skipped here.
 */
(()=>{
  /* The app uses index.php?url=... routing, so pathname alone is always /index.php. */
  const path=(new URLSearchParams(location.search).get('url')||'').replace(/^\/+|\/+$/g,'');
  const forms=[...document.querySelectorAll('form')].filter(f=>{
    if(f.id==='quiz-form'||f.id==='qa-form'||f.id==='truefalse-form') return false;
    const legacyFlashcards=/flashcards-legacy/i.test(path)&&!!f.querySelector('[name^="front["]');
    return (legacyFlashcards || !!f.querySelector('[name="title"],[name="quiz_title"]')) &&
      /(?:truefalse-create|fill-create|fill-quiz-edit|sentence-create|sentence-quiz-edit|flashcard-quiz-create|flashcard-quiz-edit|memory-create|memory-edit|pairs-create|pairs-edit|flashcards-legacy|matching(?:-edit)?|roulette(?:-edit)?|letters-create|letters-quiz-edit)/i.test(path);
  });
  if(!forms.length)return;

  function modeFor(){
    if(/truefalse-create/.test(path))return 'truefalse';
    if(/fill-(?:create|quiz-edit)/.test(path))return 'fill';
    if(/sentence-(?:create|quiz-edit)/.test(path))return 'sentence';
    if(/flashcard-quiz-(?:create|edit)/.test(path))return 'flashcards';
    if(/memory-(?:create|edit)/.test(path))return 'memory';
    if(/pairs-(?:create|edit)/.test(path))return 'pairs';
    if(/flashcards-legacy/.test(path))return 'legacy-flashcards';
    if(/matching(?:-edit)?/.test(path))return 'matching';
    if(/letters-(?:create|quiz-edit)/.test(path))return 'letters';
    if(/roulette(?:-edit)?/.test(path))return 'roulette';
    if(/flashcards-legacy/.test(path))return 'legacy-flashcards';
    return '';
  }
  const mode=modeFor();
  const pathParts=path.replace(/\/$/,'').split('/').filter(Boolean);
  let builderId=0;
  const last=pathParts[pathParts.length-1];
  if(/^\d+$/.test(last) && !/(?:truefalse-create|fill-create|sentence-create|flashcard-quiz-create|memory-create|pairs-create|matching|roulette|flashcards-legacy|letters-create)$/.test(pathParts[pathParts.length-2]||'')) builderId=Number(last);
  if(/-(?:edit|play)\/\d+$/.test(path)) builderId=Number(last);

  forms.forEach(form=>{
    // The footer can be evaluated again after partial UI updates. Bind autosave once per form.
    if(form.dataset.qsGlobalAutosaveBound==='1') return;
    form.dataset.qsGlobalAutosaveBound='1';
    const title=form.querySelector('[name="title"],[name="quiz_title"]');
    const status=document.createElement('span');status.className='muted qs-autosave-global-status';status.style.marginLeft='10px';
    const actions=form.querySelector('.actions')||form.querySelector('button[type="submit"]')?.parentElement;
    if(actions)actions.appendChild(status);else form.insertBefore(status,form.firstChild);
    let timer=0,busy=false,pending=false;
    const signature=()=>{const fd=new FormData(form),rows=[];fd.forEach((value,key)=>{if(value instanceof File)return;if(/^(csrf|builder_mode|builder_id|course_id|autosave)$/i.test(key)||/(^|[_\[])id(?:\]|\[|$)/i.test(key))return;rows.push([key,String(value)]);});return JSON.stringify(rows);};
    let lastSavedSignature=builderId>0?signature():'';
    const courseIdFromPath=(()=>{const m=path.match(/(?:truefalse-create|fill-create|sentence-create|flashcard-quiz-create|memory-create|pairs-create|matching|roulette|flashcards-legacy|letters-create)\/(\d+)/);return m?Number(m[1]):0})();
    const schedule=(delay=1500)=>{clearTimeout(timer);status.textContent='Несохранённые изменения…';timer=setTimeout(save,delay)};
    async function save(){
      if(title && !title.value.trim()){status.textContent='Введите название — после этого включится автосохранение';return;}
      const sentSignature=signature();
      if(builderId>0&&sentSignature===lastSavedSignature){status.textContent='✓ Все изменения сохранены';return;}
      if(busy){pending=true;return;}
      busy=true;pending=false;status.textContent='Сохраняем автоматически…';
      try{
        const fd=new FormData(form);
        // File inputs are intentionally uploaded on the explicit Save action, not on every autosave.
        // This avoids duplicate orphan uploads while typing and lets existing media paths be preserved.
        form.querySelectorAll('input[type="file"]').forEach(input=>{if(input.name)fd.delete(input.name);});
        fd.append('builder_mode',mode);fd.append('builder_id',String(builderId||0));fd.append('course_id',String(courseIdFromPath||0));fd.append('autosave','1');
        const controller=new AbortController(),timeout=window.setTimeout(()=>controller.abort(),18000);
        let r,data;try{r=await fetch('<?=url('builder-autosave')?>',{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'},signal:controller.signal});data=await r.json().catch(()=>({}));}finally{window.clearTimeout(timeout);}
        if(!r.ok||!data.ok)throw new Error(data.error||('HTTP '+r.status));
        const writeIndexedIds=(array,namePattern)=>{if(!array)return;Object.entries(array).forEach(([index,id])=>{const field=form.querySelector(`[name=\"${namePattern.replace('{i}',index)}\"]`);if(field)field.value=String(id||0);});};
        const writeRepeatedIds=(array,name)=>{if(!array)return;const fields=form.querySelectorAll(`[name=\"${name}\"]`);Object.entries(array).forEach(([index,id])=>{if(fields[Number(index)])fields[Number(index)].value=String(id||0);});};
        if(mode==='matching') writeIndexedIds(data.pair_ids,'pair_id[{i}]');
        if(mode==='memory' && data.card_ids){Object.entries(data.card_ids).forEach(([slot,id])=>{const field=form.querySelector(`[name=\"card_id[${slot}]\"]`);if(field)field.value=String(id||0);});}
        if(mode==='roulette') writeIndexedIds(data.segment_ids,'segment_id[{i}]');
        if(mode==='fill'){if(form.querySelector('[name^=\"items[\"]'))writeIndexedIds(data.item_ids,'items[{i}][id]');else writeRepeatedIds(data.item_ids,'item_id[]');}
        if(mode==='sentence' || mode==='letters') writeRepeatedIds(data.item_ids,'item_id[]');
        if(mode==='flashcards'||mode==='legacy-flashcards') writeRepeatedIds(data.item_ids,'flashcard_id[]');
        builderId=Number(data.builder_id||builderId||0);
        if(data.redirect_url && builderId){
          /* Switch the same page from "create" to "edit" without reload. */
          if(history.replaceState && data.redirect_url!==location.pathname)history.replaceState({},'',data.redirect_url);
          if(mode==='truefalse'){
            /* truefalse has no separate edit route; keep its create endpoint and carry the id. */
            let h=form.querySelector('[name="builder_id"]');if(!h){h=document.createElement('input');h.type='hidden';h.name='builder_id';form.appendChild(h)}h.value=String(builderId);
          }else form.action=data.redirect_url;
        }
        lastSavedSignature=sentSignature;
        status.textContent='✓ Автоматически создано и сохранено '+(data.saved_at||'');
      }catch(e){console.warn('QuizSpace builder autosave:',e);status.textContent=e.name==='AbortError'?'⚠ Сервер долго не отвечает. Изменения не подтверждены':'⚠ Автосохранение не удалось';}
      finally{busy=false;if(pending||signature()!==lastSavedSignature){pending=false;schedule(650)}}
    }
    form.addEventListener('input',()=>schedule(),true);
    form.addEventListener('change',e=>{
      if(e.target && e.target.matches('input[type="file"]')){
        status.textContent='Файл буде завантажено після натискання «Зберегти»';
        return;
      }
      schedule();
    },true);
    form.addEventListener('click',e=>{if(e.target.closest('button')&&!e.target.closest('[type="submit"]'))setTimeout(()=>schedule(350),100)},true);
    form.addEventListener('submit',()=>clearTimeout(timer),true);
    /* A new builder is created as soon as the user enters a title or adds/edits content. */
    if(!title || title.value.trim())status.textContent='Автосоздание и автосохранение включены';
  });
})();
</script>

<!-- Click any content image to open it full size. -->
<div id="qs-lightbox" hidden style="position:fixed;inset:0;z-index:10000;background:rgba(0,0,0,.86);display:none;align-items:center;justify-content:center;padding:20px;cursor:zoom-out"><img alt="" style="max-width:100%;max-height:100%;object-fit:contain;border-radius:6px;box-shadow:0 10px 40px rgba(0,0,0,.5)"></div>
<script>
(function(){
  var box=document.getElementById('qs-lightbox'); if(!box) return;
  var big=box.querySelector('img');
  var sel='img.question-image,img.editor-image,img.card-image,img.match-image,img.live-question-image,img.live-player-question-image,img.qs-zoomable';
  function open(src){ big.src=src; box.hidden=false; box.style.display='flex'; }
  function close(){ box.style.display='none'; box.hidden=true; big.removeAttribute('src'); }
  document.addEventListener('click',function(e){
    if(box.contains(e.target)) { close(); return; }
    var img=e.target.closest&&e.target.closest(sel);
    if(img&&img.getAttribute('src')){ e.preventDefault(); open(img.getAttribute('src')); }
  });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape') close(); });
  document.querySelectorAll(sel).forEach(function(i){ i.style.cursor='zoom-in'; });
})();
</script>

</body></html>
