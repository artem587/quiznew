<div class="qs-game-shell">
<div class="qs-game-header"><div><span class="qs-game-type">Правда чи хиба</span><h1>Новий квіз</h1><p>Створіть квіз і додайте до нього потрібну кількість тверджень.</p></div><a class="btn ghost" href="<?=url('course/'.$courseId)?>">← Назад</a></div>
<form method="post" enctype="multipart/form-data" class="qs-game-builder" id="truefalse-form">
<input type="hidden" name="csrf" value="<?=csrf()?>">
<input type="hidden" name="builder_id" id="tf-builder-id" value="0">
<div class="qs-item-card"><label>Назва квізу<input name="title" placeholder="Наприклад: Граматика — правда чи хиба"></label></div>
<div id="tfItems">
<div class="qs-item-card tf-item">
<input type="hidden" name="item_id[]" value="0">
<div class="qs-item-card__head"><div class="qs-item-card__num">1</div></div>
<label>Твердження<textarea name="statement[]" placeholder="She goes to school every day."></textarea></label>
<label>Зображення твердження (необов’язково)<input type="file" name="image_file_0" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>" accept="image/*"></label><label>Правильна відповідь<select name="correct[]"><option value="true">Правда</option><option value="false">Хиба</option></select></label>
</div></div>
<div class="qs-inline-actions"><button type="button" class="btn ghost" id="addTf">＋ Додати твердження</button><span id="tf-autosave-status" class="muted" aria-live="polite"></span><button class="btn primary">Створити квіз</button></div>
</form>
<script>
(()=>{
 const form=document.getElementById('truefalse-form'), box=document.getElementById('tfItems'), addBtn=document.getElementById('addTf');
 const status=document.getElementById('tf-autosave-status'), idInput=document.getElementById('tf-builder-id'), title=form.querySelector('[name="title"]');
 let n=box.querySelectorAll('.tf-item').length||1, timer=0,busy=false,pending=false,builderId=0,lastSavedSignature='';
 const setStatus=t=>status.textContent=t;
 function formSignature(){const fd=new FormData(form),items=[];for(const [key,value] of fd.entries()){if(value instanceof File)continue;if(['csrf','builder_id','course_id','autosave'].includes(key)||key==='item_id[]')continue;items.push([key,String(value)]);}return JSON.stringify(items);}
 function renumberItems(){[...box.querySelectorAll('.tf-item')].forEach((row,i)=>{const num=row.querySelector('.qs-item-card__num');if(num)num.textContent=String(i+1);const file=row.querySelector('input[type="file"]');if(file)file.name=`image_file_${i}`;});n=box.querySelectorAll('.tf-item').length;}
 function addItem(){n++;const d=document.createElement('div');d.className='qs-item-card tf-item';d.innerHTML=`<input type="hidden" name="item_id[]" value="0"><div class="qs-item-card__head"><div class="qs-item-card__num">${n}</div><button type="button" class="btn danger remove-row">🗑</button></div><label>Твердження<textarea name="statement[]" placeholder="Введіть твердження"></textarea></label><label>Зображення твердження (необов’язково)<input type="file" name="image_file_${n-1}" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>" accept="image/*"></label><label>Правильна відповідь<select name="correct[]"><option value="true">Правда</option><option value="false">Хиба</option></select></label>`;box.appendChild(d);schedule();}
 addBtn.addEventListener('click',addItem);
 box.addEventListener('click',e=>{if(e.target.closest('.remove-row')){const row=e.target.closest('.tf-item');if(box.children.length<=1)return;row.remove();renumberItems();schedule();}});
 async function save(){
   if(busy){pending=true;return false;}
   const signature=formSignature();
   if(builderId>0&&signature===lastSavedSignature)return true;
   if(!title.value.trim()){setStatus('Введіть назву квізу, щоб зберегти зображення.');return false;}
   busy=true;pending=false;setStatus('Зберігаємо автоматично…');
   let saved=false;
   const controller=new AbortController(),timeout=window.setTimeout(()=>controller.abort(),18000);
   try{
     const fd=new FormData(form);form.querySelectorAll('input[type="file"]').forEach(input=>fd.delete(input.name));fd.set('builder_mode','truefalse');fd.set('builder_id',String(builderId||0));fd.set('course_id','<?= (int)$courseId ?>');fd.set('autosave','1');
     const r=await fetch('<?=url('builder-autosave')?>',{method:'POST',body:fd,credentials:'same-origin',signal:controller.signal,headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}});
     const data=await r.json().catch(()=>({}));if(!r.ok||!data.ok)throw new Error(data.error||`Помилка автозбереження (${r.status})`);
     builderId=Number(data.builder_id||0);idInput.value=String(builderId);if(data.item_ids&&typeof data.item_ids==='object'){const hidden=[...box.querySelectorAll('input[name="item_id[]"]')];Object.entries(data.item_ids).forEach(([i,id])=>{if(hidden[Number(i)])hidden[Number(i)].value=String(id||0);});}lastSavedSignature=signature;setStatus('✓ Автоматично збережено '+(data.saved_at||''));saved=true;
     window.setTimeout(retryPendingImages,0);
   }catch(e){setStatus(e.name==='AbortError'?'⚠ Сервер не ответил за 18 секунд. Изменения остались в форме.':'⚠ '+(e.message||'Не удалось автосохранить'));}
   finally{window.clearTimeout(timeout);busy=false;if(pending||formSignature()!==signature){pending=false;schedule(650);}}
   return saved;
 }
 function schedule(delay=1500){clearTimeout(timer);setStatus('Є незбережені зміни…');timer=setTimeout(save,delay);}
 const activeUploads=new WeakMap();
 const waitForSave=async()=>{clearTimeout(timer);const started=Date.now();while(busy&&Date.now()-started<19000)await new Promise(resolve=>setTimeout(resolve,60));if(busy)throw new Error('Попереднє збереження ще триває. Повторіть спробу за кілька секунд.');return await save();};
 function showImageMessage(input,message,isError=true){
   const label=input.closest('label');let note=label?.nextElementSibling;
   if(!note||!note.classList.contains('tf-image-upload-status')){note=document.createElement('p');note.className='tf-image-upload-status muted';label?.insertAdjacentElement('afterend',note);}
   note.textContent=message;note.classList.toggle('is-error',!!isError);
 }
 async function sendTrueFalseImageUpload(endpoint,body){
   const controller=new AbortController(),timeout=window.setTimeout(()=>controller.abort(),45000);
   try{
     const options={method:'POST',body,credentials:'same-origin',signal:controller.signal,headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}};
     let response=await fetch(endpoint,options);let data=await response.json().catch(()=>({}));
     if(response.status===419&&data.csrf){const token=form.querySelector('[name="csrf"]');if(token)token.value=String(data.csrf);body.set('csrf',String(data.csrf));response=await fetch(endpoint,options);data=await response.json().catch(()=>({}));}
     return {response,data};
   }catch(error){if(error.name==='AbortError')throw new Error('Завантаження перевищило 45 секунд. Перевірте з’єднання та ліміт PHP на хостингу.');throw error;}
   finally{window.clearTimeout(timeout);}
 }
 async function uploadTrueFalseImage(input){
   if(!(input instanceof HTMLInputElement)||!input.files?.[0])return false;
   const active=activeUploads.get(input);if(active)return active;
   const row=input.closest('.tf-item'),hidden=row?.querySelector('input[name="item_id[]"]'),file=input.files[0];
   const maxBytes=Math.max(1,Number(input.dataset.maxBytes)||8*1024*1024);
   if(file.size<1||file.size>maxBytes){showImageMessage(input,`Оберіть JPG, PNG, WEBP або GIF розміром до ${(maxBytes/1048576).toFixed(2)} МБ.`);return false;}
   if(/\.(heic|heif)$/i.test(file.name)||/^image\/(heic|heif)$/i.test(String(file.type||''))){showImageMessage(input,'HEIC/HEIF поки не підтримуються. Збережіть фото як JPG або PNG.');return false;}
   const task=(async()=>{
     input.disabled=true;
     try{
       input.dataset.qsImagePending='1';
       const saved=await waitForSave();
       const questionId=Number(hidden?.value||0);
       if(!saved||!builderId||questionId<1)throw new Error('Заповніть твердження та дочекайтеся його автозбереження. Зображення залишилося вибраним — завантаження повториться автоматично.');
       const body=new FormData();body.append('csrf',form.querySelector('[name="csrf"]')?.value||'');body.append('question_id',String(questionId));body.append('image',file,file.name);
       const {response,data}=await sendTrueFalseImageUpload('<?=url('truefalse-image-upload')?>/'+encodeURIComponent(String(builderId)),body);if(!response.ok||!data.ok)throw new Error(data.error||`Не вдалося завантажити зображення (HTTP ${response.status}).`);
       const label=input.closest('label');let preview=label?.nextElementSibling;
       if(!preview||!preview.classList.contains('tf-image-upload-preview')){preview=document.createElement('div');preview.className='tf-image-upload-preview';label?.insertAdjacentElement('afterend',preview);}
       preview.replaceChildren();const image=document.createElement('img');image.className='editor-image small';image.src=data.url||data.path;image.alt='Збережене зображення твердження';const caption=document.createElement('span');caption.className='muted';caption.textContent='Зображення збережено';preview.append(image,caption);input.dataset.qsImagePath=data.path||'';
       input.value='';delete input.dataset.qsImagePending;showImageMessage(input,'✓ Зображення завантажено та прив’язано до твердження.',false);setStatus('✓ Зображення збережено');return true;
     }catch(error){showImageMessage(input,error.message||'Не вдалося завантажити зображення.');setStatus('⚠ '+(error.message||'Не вдалося завантажити зображення.'));return false;}
     finally{input.disabled=false;}
   })();
   activeUploads.set(input,task);try{return await task;}finally{if(activeUploads.get(input)===task)activeUploads.delete(input);}
 }
 function retryPendingImages(){box.querySelectorAll('input[type="file"][data-qs-image-pending="1"]').forEach(input=>{if(Number(input.closest('.tf-item')?.querySelector('input[name="item_id[]"]')?.value||0)>0)uploadTrueFalseImage(input);});}
 form.addEventListener('input',event=>{if(event.target.type!=='file')schedule();},true);
 form.addEventListener('change',event=>{if(event.target instanceof HTMLInputElement&&event.target.type==='file'){uploadTrueFalseImage(event.target);return;}schedule();},true);
 let resubmitting=false;
 form.addEventListener('submit',async event=>{
   if(resubmitting)return;
   event.preventDefault();clearTimeout(timer);
   const submitter=event.submitter;
   const pending=[...form.querySelectorAll('input[type="file"][name^="image_file_"]')].filter(input=>input.files?.length);
   const results=await Promise.all(pending.map(uploadTrueFalseImage));
   if(results.some(result=>!result))return;
   const saved=await waitForSave();if(!saved){setStatus('⚠ Не вдалося зберегти квиз. Перевірте назву та твердження.');return;}
   resubmitting=true;if(typeof form.requestSubmit==='function')form.requestSubmit(submitter||undefined);else form.submit();
 },true);
 setStatus('Автосоздание и автосохранение включены');
})();
</script>
