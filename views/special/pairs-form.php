<?php $existing=$cards??($set['cards']??[]); ?>
<div class="section-title">
  <div><span class="eyebrow">ОКРЕМИЙ РЕЖИМ · ПОШУК ОДНАКОВИХ ПАР</span><h1><?=!empty($set)?'Редагування набору':'Новий набір пар'?></h1><p class="muted">Кожна картка автоматично дублюється. Учень відкриває дві картки: однакові пари зникають із поля.</p></div>
  <a class="btn ghost" href="<?=url('course/'.$courseId)?>">← Назад</a>
</div>
<form method="post" enctype="multipart/form-data" id="pairsBuilder">
  <input type="hidden" name="csrf" value="<?=csrf()?>">
  <div class="card"><label>Назва набору<input name="title" required value="<?=e($set['title']??'')?>" placeholder="Наприклад: English vocabulary"></label></div>
<?php $qsInteractionGameType='pairs'; $qsInteractionSettings=qs_interaction_settings_for_row($set??null,'pairs'); require __DIR__.'/../layout/interaction-settings.php'; ?>
<div class="card"><label>Час на гру, секунди <span class="muted">(порожньо = автоматично)</span><input name="time_limit_seconds" type="number" min="30" max="600" value="<?=e($set['time_limit_seconds']??'')?>" placeholder="авто"></label></div>
  <div id="pairsItems" class="memory-grid-editor">
  <?php foreach($existing as $i=>$card): $slot=(int)$card['card_number']; ?>
    <div class="card memory-item pair-editor-item" data-slot="<?=$slot?>">
      <div class="item-head"><b>#<?=$i+1?></b><button type="button" class="btn danger remove-pair-row">🗑</button></div>
      <input type="hidden" name="card_slot[]" value="<?=$slot?>">
      <label>Що буде написано на картці<input name="card_text[<?=$slot?>]" value="<?=e($card['text_content']??'')?>" placeholder="Наприклад: Apple"></label>
      <label>Завантажити зображення з пристрою<input type="file" name="card_image_<?=$slot?>" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>" accept="image/*"></label><span class="muted" data-image-status></span>
      <label>Або посилання на зображення<input name="card_image_url[<?=$slot?>]" value="<?=preg_match('~^https?://~i',(string)($card['image_path']??''))?e($card['image_path']):''?>" placeholder="https://.../image.jpg"></label>
      <?php if(!empty($card['image_path'])): ?><img class="memory-preview" src="<?=e(asset_url($card['image_path']))?>" alt="Попередній перегляд картки"><?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
  <div class="actions"><button type="button" class="btn ghost" id="addPairCard">＋ Додати картку</button><button type="submit" class="btn primary">Зберегти набір</button></div>
</form>
<script>
(()=>{
  const box=document.getElementById('pairsItems'),form=document.getElementById('pairsBuilder');let next=Math.max(0,...[...box.querySelectorAll('[data-slot]')].map(x=>Number(x.dataset.slot)||0))+1;
  function esc(v){return String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));}
  function add(value=''){
    const n=next++,d=document.createElement('div');d.className='card memory-item pair-editor-item';d.dataset.slot=n;
    d.innerHTML=`<div class="item-head"><b>#</b><button type="button" class="btn danger remove-pair-row">🗑</button></div>
      <input type="hidden" name="card_slot[]" value="${n}">
      <label>Що буде написано на картці<input name="card_text[${n}]" value="${esc(value)}" placeholder="Наприклад: Apple"></label>
      <label>Завантажити зображення з пристрою<input type="file" name="card_image_${n}" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>" accept="image/*"></label><span class="muted" data-image-status></span>
      <label>Або посилання на зображення<input name="card_image_url[${n}]" placeholder="https://.../image.jpg"></label>`;
    box.appendChild(d);ren();
  }
  function ren(){box.querySelectorAll('.pair-editor-item').forEach((el,i)=>{const b=el.querySelector('.item-head b');if(b)b.textContent='#'+(i+1);});}
  const csrf=form.querySelector('[name="csrf"]')?.value||'';
  const makeTokenKey=name=>Array.from(new TextEncoder().encode(name),byte=>byte.toString(16).padStart(2,'0')).join('');
  const pendingUploads=new WeakMap(),uploadedInputs=new WeakSet();
  box.addEventListener('change',e=>{
    const input=e.target.closest('input[type="file"][name^="card_image_"]');
    if(!input||!input.files?.[0])return;
    const row=input.closest('.pair-editor-item'),file=input.files[0],max=Number(input.dataset.maxBytes)||8*1024*1024;
    if(file.size>max){alert(`Изображение больше лимита ${(max/1048576).toFixed(2)} МБ.`);input.value='';return}
    const task=(async()=>{
      let preview=row.querySelector('.memory-preview');
      if(!preview){preview=document.createElement('img');preview.className='memory-preview';preview.alt='Попередній перегляд зображення';input.closest('label').insertAdjacentElement('afterend',preview)}
      if(preview._objectUrl)URL.revokeObjectURL(preview._objectUrl);
      preview._objectUrl=URL.createObjectURL(file);preview.src=preview._objectUrl;
      const status=row.querySelector('[data-image-status]');if(status)status.textContent='Загружаем изображение…';
      const body=new FormData();body.append('csrf',form.querySelector('[name="csrf"]')?.value||csrf);body.append('image',file,file.name);
      const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),45000);
      try{
        const response=await fetch('<?=url('image-upload')?>',{method:'POST',body,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},signal:controller.signal}),data=await response.json().catch(()=>({}));
        if(!response.ok||!data.ok)throw new Error(data.error||`HTTP ${response.status}`);
        const imageField=row.querySelector('input[name^="card_image_url["]');if(imageField)imageField.value="";
        const tokenFieldName=`qs_uploaded_images[${makeTokenKey(input.name)}]`;
        let tokenField=form.querySelector(`input[name="${tokenFieldName}"]`);
        if(!tokenField){tokenField=document.createElement('input');tokenField.type='hidden';tokenField.name=tokenFieldName;form.appendChild(tokenField)}
        tokenField.value=data.token||'';uploadedInputs.add(input);preview.src=data.url||data.path;
        if(preview._objectUrl){URL.revokeObjectURL(preview._objectUrl);delete preview._objectUrl}
        input.value='';if(status)status.textContent='✓ Изображение загружено; сохраните набор';
      }catch(error){if(status)status.textContent='⚠ '+(error.name==='AbortError'?'Загрузка заняла больше 45 секунд. Повторите попытку.':error.message);throw error}
      finally{clearTimeout(timeout)}
    })();
    pendingUploads.set(input,task);task.finally(()=>{if(pendingUploads.get(input)===task)pendingUploads.delete(input)}).catch(()=>{});
  });
  form.addEventListener('submit',async e=>{
    const files=[...form.querySelectorAll('input[type="file"]')].filter(x=>x.files?.length&&!uploadedInputs.has(x));
    if(files.some(x=>x.files[0].size>(Number(x.dataset.maxBytes)||8*1024*1024))){e.preventDefault();alert('Уменьшите размер изображения перед сохранением.');return}
    const active=files.map(x=>pendingUploads.get(x)).filter(Boolean);
    if(active.length){e.preventDefault();try{await Promise.all(active);form.requestSubmit(e.submitter||undefined)}catch(_){}}
  });
  document.getElementById('addPairCard').addEventListener('click',()=>add());
  box.addEventListener('click',e=>{if(e.target.closest('.remove-pair-row')){e.target.closest('.pair-editor-item').remove();if(!box.children.length){add();add();}ren();}});
  if(!box.children.length){add();add();}
})();
</script>
