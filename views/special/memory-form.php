<?php $existing=$set['cards']??[]; $shuffleCards=!empty($set['shuffle_cards']); ?>
<div class="section-title">
  <div><span class="eyebrow">ЗАКРИТІ КАРТКИ</span><h1><?=e($set['title']??'Новий набір')?></h1><p class="muted">На закритій стороні видно тільки номер. Усередині можна додати інформацію, тест, вставку слова, складання речення або слова.</p></div>
  <a class="btn ghost" href="<?=url('course/'.$courseId)?>">← Назад</a>
</div>

<form method="post" enctype="multipart/form-data" id="memoryEditorForm">
<input type="hidden" name="csrf" value="<?=csrf()?>">
<div class="card memory-set-settings">
  <label>Назва набору<input name="title" required value="<?=e($set['title']??'')?>" placeholder="Наприклад: Animals"></label>
  <label>Час на гру, секунди <span class="muted">(порожньо = автоматично)</span><input name="time_limit_seconds" type="number" min="30" max="600" value="<?=e($set['time_limit_seconds']??'')?>" placeholder="авто"></label>
  <label class="inline-check"><input type="checkbox" name="shuffle_cards" value="1" <?=$shuffleCards?'checked':''?>> Перемішувати та перенумеровувати картки під час нового проходження</label>
</div>
<?php $qsInteractionGameType='memory'; $qsInteractionSettings=qs_interaction_settings_for_row($set??null,'memory'); require __DIR__.'/../layout/interaction-settings.php'; ?>
<div id="memoryItems" class="memory-grid-editor"></div>
<div class="actions"><button type="button" class="btn ghost" id="addCard">＋ Додати картку</button><button type="submit" class="btn primary">Зберегти</button></div>
</form>

<script>
const existing=<?=json_encode(array_values($existing),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
const box=document.getElementById('memoryItems'),form=document.getElementById('memoryEditorForm');let next=1;
const escAttr=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
function parseOptions(data){let value=data.options_json??[];if(typeof value==='string'){try{value=JSON.parse(value)}catch(_){value=[]}}return Array.isArray(value)?value.map(x=>typeof x==='string'?x:String(x?.text??'')):[];}
function parseTask(data){let value=data.task_json??data.task_payload??{};if(typeof value==='string'){try{value=JSON.parse(value)}catch(_){value={}}}return value&&typeof value==='object'?value:{};}
function uid(){return (window.crypto?.randomUUID?.()||('t'+Date.now().toString(36)+Math.random().toString(36).slice(2)));}
function optionMarkup(n,values,correct){const list=values.length?values:['',''];return list.map((value,i)=>`<label class="memory-option-row"><span>Варіант ${i+1}</span><input type="text" name="card_options[${n}][${i}]" value="${escAttr(value)}" maxlength="500" placeholder="Введіть варіант"><span class="memory-option-correct"><input type="radio" name="card_correct[${n}]" value="${i}" ${Number(correct)===i?'checked':''} aria-label="Правильний варіант ${i+1}"> Правильна</span></label>`).join('');}
function taskMarkup(type,task){
 if(type==='fill')return `<div class="memory-task-fields"><label>Речення з пропуском<textarea data-task-sentence rows="2" maxlength="2000" placeholder="She _____ to school every day.">${escAttr(task.sentence_template||task.sentence||'')}</textarea></label><label>Правильне слово<input data-task-answer maxlength="200" value="${escAttr(task.correct_answer||task.answer||'')}" placeholder="goes"></label><label>Варіанти слів <span class="muted">(кожен з нового рядка)</span><textarea data-task-options rows="3" maxlength="2000" placeholder="goes&#10;go&#10;going&#10;gone">${escAttr((task.options||[]).join('\n'))}</textarea></label><label class="inline-check"><input type="checkbox" data-task-manual ${task.allow_manual?'checked':''}> Дозволити ручне введення відповіді (без вибору зі списку)</label></div>`;
 if(type==='sentence')return `<div class="memory-task-fields"><label>Правильне речення<input data-task-sentence maxlength="2000" value="${escAttr(task.sentence||task.correct_sentence||'')}" placeholder="I usually go to school by bus."></label><p class="muted">Гравець побачить окремі перемішані слова та збиратиме їх у правильному порядку.</p></div>`;
 if(type==='letters')return `<div class="memory-task-fields"><label>Правильне слово<input data-task-answer maxlength="64" value="${escAttr(task.correct_answer||task.answer||'')}" placeholder="APPLE"></label><p class="muted">Кожна літера буде окремою плиткою. Повторювані літери матимуть окремі ID.</p></div>`;
 return '';
}
function card(data={},num){
 const n=num||next++,d=document.createElement('div');d.className='card memory-item';d.dataset.n=n;
 const rawType=String(data.content_type||'info'),taskType=String(data.task_type||'fill');
 const type=rawType==='task'&&['fill','sentence','letters'].includes(taskType)?taskType:(rawType==='question'?'question':'info');
 const opts=parseOptions(data),correct=data.correct_option_index??0,task=parseTask(data);
 d.innerHTML=`<div class="item-head"><b>Картка #${n}</b><button type="button" class="btn danger remove">🗑 Видалити</button></div>
 <input type="hidden" name="card_slot[]" value="${n}"><input type="hidden" name="card_id[${n}]" value="${escAttr(data.id||'')}">
 <label>Тип вмісту<select name="card_type[${n}]" class="memory-card-type"><option value="info" ${type==='info'?'selected':''}>Інформаційна картка</option><option value="question" ${type==='question'?'selected':''}>Питання з варіантами відповіді</option><option value="fill" ${type==='fill'?'selected':''}>Вставити пропущене слово</option><option value="sentence" ${type==='sentence'?'selected':''}>Скласти речення</option><option value="letters" ${type==='letters'?'selected':''}>Скласти слово з літер</option></select></label>
 <label class="memory-question-label">${type==='question'?'Текст питання':'Завдання / інструкція'}<input name="card_question[${n}]" value="${escAttr(data.question_text||'')}" maxlength="1000" placeholder="Наприклад: Complete the sentence"></label>
 <div class="memory-info-fields" ${type==='info'?'':'hidden'}><label>Текст усередині відкритої картки<textarea name="card_text[${n}]" rows="3" maxlength="5000" placeholder="Факт, визначення або опис">${escAttr(data.text_content||'')}</textarea></label><label>Аудіофайл<input type="file" name="card_audio_file_${n}" accept="audio/*"></label><label>Аудіо-посилання<input name="card_audio[${n}]" value="${escAttr(data.audio_url||'')}" placeholder="https://.../audio.mp3"></label></div>
 <div class="memory-question-fields" ${type==='question'?'':'hidden'}><div class="memory-options-list">${optionMarkup(n,opts,correct)}</div><button type="button" class="btn ghost add-memory-option">＋ Додати варіант</button><p class="muted">Позначте правильний варіант перемикачем «Правильна». Мінімум два варіанти.</p></div>
 <div class="memory-task-editor" ${['fill','sentence','letters'].includes(type)?'':'hidden'}>${taskMarkup(type,task)}<input type="hidden" name="card_task_json[${n}]" data-task-json value="${escAttr(JSON.stringify(task))}"></div>
 <label>Зображення картки<input type="file" name="card_image_${n}" data-max-bytes="<?= (int)($qsUploadMaxBytes??8388608) ?>" accept="image/jpeg,image/png,image/webp,image/gif"></label>
 <label>Або URL зображення<input name="card_image_url[${n}]" value="${String(data.image_path||'').startsWith('http')?escAttr(data.image_path):''}" placeholder="https://.../image.jpg"></label>
 ${data.image_path?`<img class="memory-preview" src="${String(data.image_path).startsWith('http')?escAttr(data.image_path):'<?=e(base_url())?>/'+escAttr(String(data.image_path).replace(/^\//,''))}" alt="Попередній перегляд">`:''}
 <div class="audio-tools"><button type="button" class="btn ghost speak">🔊 Озвучити текст</button><button type="button" class="btn ghost gtranslate">🌐 Google Translate</button></div>`;
 box.appendChild(d);updateType(d,false);
}
function updateType(item,reset=true){const type=item.querySelector('.memory-card-type').value,question=type==='question',task=['fill','sentence','letters'].includes(type);item.querySelector('.memory-question-label').firstChild.textContent=question?'Текст питання':task?'Завдання / інструкція':'Текст / опис картки';item.querySelector('.memory-info-fields').hidden=type!=='info';item.querySelector('.memory-question-fields').hidden=!question;item.querySelector('.memory-task-editor').hidden=!task;if(reset){item.querySelector('.memory-task-editor').innerHTML=taskMarkup(type,{})+`<input type="hidden" name="card_task_json[${item.dataset.n}]" data-task-json value="">`;}}
if(existing.length){existing.forEach(x=>{card(x,Number(x.card_number));next=Math.max(next,Number(x.card_number)+1)});}else{card({},1);card({},2);}
document.getElementById('addCard').onclick=()=>card();
box.addEventListener('change',e=>{const item=e.target.closest('.memory-item');if(item&&e.target.matches('.memory-card-type')){updateType(item);syncTask(item);}});
form.addEventListener('input',e=>{const item=e.target.closest('.memory-item');if(item&&e.target.closest('.memory-task-editor'))syncTask(item);},true);
box.addEventListener('click',e=>{const item=e.target.closest('.memory-item');if(!item)return;
 if(e.target.closest('.remove')){item.remove();return;}
 if(e.target.closest('.add-memory-option')){const n=item.dataset.n,list=item.querySelector('.memory-options-list'),count=list.querySelectorAll('.memory-option-row').length;if(count>=8)return;const values=[...list.querySelectorAll('input[type=text]')].map(x=>x.value);list.innerHTML=optionMarkup(n,[...values,''],-1);return;}
 if(e.target.closest('.speak')){const input=item.querySelector('textarea[name^="card_text"]')||item.querySelector('input[name^="card_question"]'),t=input?.value||'';if(t&&'speechSynthesis'in window){if(window.qsSpeak)window.qsSpeak(t,'en-US');else{speechSynthesis.cancel();const u=new SpeechSynthesisUtterance(t);u.lang='en-US';speechSynthesis.speak(u);}}}
 if(e.target.closest('.gtranslate')){const input=item.querySelector('textarea[name^="card_text"]')||item.querySelector('input[name^="card_question"]'),t=input?.value||'';if(t)window.open('https://translate.google.com/?sl=auto&tl=en&text='+encodeURIComponent(t)+'&op=translate','_blank');}
});
function syncTask(item){const type=item.querySelector('.memory-card-type').value;if(!['fill','sentence','letters'].includes(type))return;
 const data={};
 if(type==='fill'){
  data.sentence_template=item.querySelector('[data-task-sentence]')?.value.trim()||'';data.correct_answer=item.querySelector('[data-task-answer]')?.value.trim()||'';data.options=(item.querySelector('[data-task-options]')?.value||'').split(/\r?\n/).map(x=>x.trim()).filter(Boolean);data.allow_manual=!!item.querySelector('[data-task-manual]')?.checked;
 }else if(type==='sentence'){
  data.sentence=item.querySelector('[data-task-sentence]')?.value.trim()||'';const words=data.sentence.split(/\s+/).filter(Boolean);const previous=parseTask({task_json:item.querySelector('[data-task-json]')?.value||'{}'});const same=Array.isArray(previous.tokens)&&previous.tokens.length===words.length&&previous.tokens.every((token,i)=>String(token.text)===words[i]);data.tokens=words.map((word,i)=>({id:same?String(previous.tokens[i].id):uid(),text:word,order:i}));
 }else{
  data.correct_answer=item.querySelector('[data-task-answer]')?.value.trim()||'';const chars=Array.from(data.correct_answer);const previous=parseTask({task_json:item.querySelector('[data-task-json]')?.value||'{}'});const same=Array.isArray(previous.letters)&&previous.letters.length===chars.length&&previous.letters.every((tile,i)=>String(tile.text)===chars[i]);data.letters=chars.map((letter,i)=>({id:same?String(previous.letters[i].id):uid(),text:letter,order:i}));
 }
 item.querySelector('[data-task-json]').value=JSON.stringify(data);
}
form.addEventListener('submit',()=>{box.querySelectorAll('.memory-item').forEach(syncTask);});
</script>
<style>
.memory-item{display:grid;gap:12px}.memory-item [hidden]{display:none!important}.memory-option-row{display:grid;grid-template-columns:100px minmax(0,1fr) auto;gap:8px;align-items:center;margin:8px 0}.memory-option-correct{display:flex;align-items:center;gap:5px;white-space:nowrap;font-size:13px}.memory-option-correct input{width:auto}.memory-question-fields,.memory-info-fields,.memory-task-fields{padding:12px;border:1px solid var(--line);border-radius:5px;background:var(--surface-soft)}.memory-task-fields{display:grid;gap:10px}.memory-set-settings{display:grid;gap:12px}
@media(max-width:650px){.memory-option-row{grid-template-columns:1fr;gap:5px}.memory-option-correct{white-space:normal}}
</style>
