<div class="qs-game-shell">
<div class="section-title"><div><span class="eyebrow">ПИТАННЯ → ВІДПОВІДЬ</span><h1><?=($createMode??false)?'Новий квіз':'Редагування квізу'?></h1><p class="muted">Викладач вводить лише запитання та правильну відповідь. Варіанти для учня система автоматично формує з відповідей цього квізу.</p></div><a class="btn ghost" href="<?=url('course/'.$courseId)?>">← Назад</a></div>
<form method="post" class="qs-game-builder" id="qa-form" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=csrf()?>">
<div class="card"><label>Назва квізу<input name="title" value="<?=e($quiz['title']??'')?>" required placeholder="Vocabulary Practice"></label>
<label>Кількість варіантів відповіді для учня
<select name="option_count">
<option value="2" <?=((int)($quiz['qa_option_count']??4)===2?'selected':'')?>>2</option>
<option value="3" <?=((int)($quiz['qa_option_count']??4)===3?'selected':'')?>>3</option>
<option value="4" <?=((int)($quiz['qa_option_count']??4)===4?'selected':'')?>>4</option>
</select>
<span class="muted">Правильна відповідь і випадкові варіанти з інших запитань цього квізу.</span>
</label>
<label>Кількість запитань за одну спробу
<select name="question_limit">
<option value="0" <?=((int)($quiz['qa_question_limit']??0)===0?'selected':'')?>>Усі запитання (у випадковому порядку)</option>
<?php foreach([5,10,15,20,30,50,100] as $limit): ?><option value="<?=$limit?>" <?=((int)($quiz['qa_question_limit']??0)===$limit?'selected':'')?>><?=$limit?> випадкових запитань</option><?php endforeach; ?>
</select>
<span class="muted">Якщо у квізі більше запитань, ніж вибрано, під час кожного запуску система формуватиме нову випадкову добірку. Повторюваний текст допустимий: кожне збережене запитання має власний ID і відображається окремо.</span>
</label></div>
<div class="card"><div class="section-title"><h3>⚡ Швидкий імпорт запитань</h3></div><p class="muted">Формат: <b>запитання — правильна відповідь; запитання — правильна відповідь; ...</b>. Підтримуються різні види тире та дефіса. Після імпорту правильні відповіді використовуються для формування варіантів.</p><textarea id="qa-text-import" rows="5" placeholder="What is the capital of France? — Paris; 2 + 2 = ? – 4; Hello — Привіт"></textarea><div class="actions"><button type="button" class="btn ghost" id="qa-import-text">＋ Перетворити на запитання</button><span id="qa-import-status" class="muted"></span></div></div>
<div id="qaItems"><?php foreach(($items??[]) as $i=>$item): ?><div class="card qa-item"><div class="item-head"><b>#<?=($i+1)?></b><button type="button" class="btn danger remove-row">🗑</button></div><input type="hidden" name="item_id[]" value="<?=e($item['id']??0)?>"><?php if(!empty($item['image_path'])): ?><img class="editor-image small" src="<?=e(asset_url((string)$item['image_path']))?>" alt=""><?php endif; ?><label class="qa-image-field">Зображення з комп’ютера<input type="file" name="qa_image_<?=$i?>" accept="image/*" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>"></label><div class="qa-editor-grid"><label class="qa-editor-pane"><span class="qa-pane-label">ЗАПИТАННЯ</span><textarea name="question_text[]" required><?=e($item['question_text']??'')?></textarea></label><label class="qa-editor-pane"><span class="qa-pane-label">ПРАВИЛЬНА ВІДПОВІДЬ</span><textarea name="correct_answer[]" required><?=e($item['correct_answer']??'')?></textarea></label></div></div><?php endforeach; ?></div>
<div class="actions"><button type="button" class="btn ghost" id="addQa">＋ Додати запитання</button><span id="qa-autosave-status" class="muted" aria-live="polite"></span><button class="btn primary"><?=($createMode??false)?'Створити квіз':'Зберегти'?></button></div>
</form>
<script>
(()=>{
  const box=document.getElementById('qaItems'), form=document.getElementById('qa-form'), title=form.querySelector('[name="title"]'), status=document.getElementById('qa-autosave-status');
  const importText=document.getElementById('qa-text-import'), importBtn=document.getElementById('qa-import-text'), importStatus=document.getElementById('qa-import-status');
  let nextId=box.querySelectorAll('.qa-item').length, timer=null, busy=false, pending=false, savedQuizId=<?= (int)($quiz['id']??0) ?>;
  const signature=()=>{const fd=new FormData(form),rows=[];fd.forEach((value,key)=>{if(value instanceof File)return;if(/^(csrf|autosave|quiz_id|course_id)$/i.test(key)||/(^|[_\[])id(?:\]|\[|$)/i.test(key))return;rows.push([key,String(value)]);});return JSON.stringify(rows);};
  let lastSavedSignature=savedQuizId>0?signature():'';
  function esc(s){return String(s).replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[c]));}
  function ren(){box.querySelectorAll('.qa-item').forEach((x,i)=>{x.querySelector('.item-head b').textContent='#'+(i+1);x.querySelectorAll('input[type="file"]').forEach(f=>{f.name='qa_image_'+i;});});}
  function add(q='',a='',id=0){const i=nextId++,d=document.createElement('div');d.className='card qa-item';d.innerHTML=`<div class="item-head"><b>#</b><button type="button" class="btn danger remove-row">🗑</button></div><input type="hidden" name="item_id[]" value="${id}"><label class="qa-image-field">Зображення з комп’ютера<input type="file" name="qa_image_${i}" accept="image/*" data-max-bytes="8388608"></label><div class="qa-editor-grid"><label class="qa-editor-pane"><span class="qa-pane-label">ЗАПИТАННЯ</span><textarea name="question_text[]" required>${esc(q)}</textarea></label><label class="qa-editor-pane"><span class="qa-pane-label">ПРАВИЛЬНА ВІДПОВІДЬ</span><textarea name="correct_answer[]" required>${esc(a)}</textarea></label></div>`;box.appendChild(d);ren();return d;}
  document.getElementById('addQa').onclick=()=>{add();schedule();};
  box.addEventListener('click',e=>{if(e.target.closest('.remove-row')){e.target.closest('.qa-item').remove();if(!box.children.length)add();ren();schedule();}});

  function importTextQuestions(){
    const raw=(importText.value||'').trim(); if(!raw){importStatus.textContent='Вставте текст для імпорту.';return;}
    const parts=raw.split(';').map(x=>x.trim()).filter(Boolean), parsed=[]; let skipped=0;
    const separator=/\s+[-‐‑‒–—―−]\s+/u;
    parts.forEach(part=>{
      const matches=[...part.matchAll(new RegExp(separator.source,'gu'))];
      let match=matches.length?matches[matches.length-1]:null;
      if(!match){
        const index=part.search(/[-‐‑‒–—―−]/u);
        if(index<=0){skipped++;return;}
        match={index,0:part[index],length:1};
      }
      const q=part.slice(0,match.index).trim(),a=part.slice(match.index+match[0].length).trim();
      if(!q||!a){skipped++;return;}
      parsed.push([q,a]);
    });
    parsed.forEach(([q,a])=>add(q,a)); ren(); importText.value='';
    importStatus.textContent=`Додано: ${parsed.length}${skipped?' · Пропущено: '+skipped:''} · Варіанти для учня автоматично формуються з відповідей на інші запитання.`;
    if(parsed.length)schedule(250);
  }
  importBtn.onclick=importTextQuestions;

  function setStatus(t){status.textContent=t;}
  function schedule(delay=1500){clearTimeout(timer);if(!title.value.trim()){setStatus('');return;}setStatus('Є незбережені зміни…');timer=setTimeout(autosave,delay);}
  async function autosave(){
    if(!title.value.trim()){setStatus('');return;} const sentSignature=signature();if(savedQuizId>0&&sentSignature===lastSavedSignature){setStatus('✓ Усі зміни збережено');return;} if(busy){pending=true;return;} busy=true;pending=false;setStatus('Зберігаємо…');
    try{
      // Keep the exact row snapshot used by this request. The teacher may add or
      // remove rows while the network request is in flight.
      const rows=[...box.querySelectorAll('.qa-item')];
      const fd=new FormData(form);fd.append('autosave','1');fd.append('quiz_id',String(savedQuizId));fd.append('course_id','<?= (int)$courseId ?>');
      const controller=new AbortController(),timeout=window.setTimeout(()=>controller.abort(),18000);
      let r,data;try{r=await fetch('<?=url('qa-quiz-autosave')?>',{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'},signal:controller.signal});data=await r.json().catch(()=>({}));}finally{window.clearTimeout(timeout);}
      if(!r.ok||!data.ok)throw new Error(data.error||('HTTP '+r.status));
      savedQuizId=Number(data.quiz_id||savedQuizId);
      // Keep each database ID in its editor row. Without this, the next autosave
      // inserts the same newly-created questions again instead of updating them.
      rows.forEach((row,index)=>{const hidden=row.querySelector('input[name="item_id[]"]');if(row.isConnected&&hidden&&Array.isArray(data.item_ids)&&data.item_ids[index]!==undefined)hidden.value=String(Number(data.item_ids[index]||0));});
      if(savedQuizId && location.pathname.indexOf('/qa-quiz-edit/')===-1 && history.replaceState)history.replaceState({},'', '<?=url('qa-quiz-edit')?>/'+savedQuizId);
      lastSavedSignature=sentSignature;
      setStatus('✓ Автосохранено '+(data.saved_at||''));
    }catch(e){console.warn('QuizSpace Q&A autosave:',e);setStatus(e.name==='AbortError'?'⚠ Сервер довго не відповідає; зміни не підтверджені':'⚠ Не вдалося автоматично зберегти');}
    finally{busy=false;if(pending||signature()!==lastSavedSignature){pending=false;schedule(650);}}
  }
  form.addEventListener('input',e=>{if(e.target.name==='title'||e.target.name==='question_text[]'||e.target.name==='correct_answer[]')schedule();});
  form.addEventListener('change',e=>{if(e.target.name==='title'||e.target.name==='option_count'||e.target.name==='question_limit')schedule();if(e.target.type==='file')waitForImageToken(e.target);});
  // The shared uploader stores the image first and binds its token afterwards; save once that token exists.
  function waitForImageToken(input){let tries=0;const t=setInterval(()=>{tries++;if(input.dataset.qsUploadToken){clearInterval(t);schedule(200);}else if(tries>240||!input.isConnected)clearInterval(t);},250);}
  if(!box.children.length){add();add();}ren();
  if(title.value.trim())setStatus('Автосохранение включено');
})();
</script>
