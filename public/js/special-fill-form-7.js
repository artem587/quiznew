(()=>{
const box=document.getElementById('fillItems');
if(!box)return;
function bind(row){
 const ta=row.querySelector('.sentence-input'),prev=row.querySelector('.blank-preview span');
 const syncPreview=()=>{if(prev)prev.textContent=ta.value.replace(/___/g,'______')};
 row.querySelector('.insert-blank').onclick=()=>{const p=ta.selectionStart,q=ta.selectionEnd;ta.setRangeText('___',p,q,'end');syncPreview();ta.focus()};
 ta.addEventListener('input',syncPreview);syncPreview();
 row.querySelector('.add-option').onclick=()=>{
  const list=row.querySelector('.option-list'),i=document.createElement('input');
  i.placeholder='Новый вариант';i.name=list.querySelector('input')?.name||'';list.appendChild(i);
 };
 row.addEventListener('click',e=>{if(e.target.closest('.remove-row')){row.remove();renumber()}});
}
function renumber(){box.querySelectorAll('.fill-item').forEach((r,i)=>{r.querySelector('.item-head b').textContent='#'+(i+1);r.querySelectorAll('.option-list input').forEach(x=>x.name=`options[${i}][]`);r.querySelectorAll('input[type="file"]').forEach(f=>f.name=`fill_image_${i}`)})}
// A cloned row must not carry the uploaded image token or preview of the row it came from.
function clearUploadState(row){row.querySelectorAll('input[name^="qs_uploaded_images"],.qs-upload-preview').forEach(n=>n.remove());row.querySelectorAll('input[type="file"]').forEach(f=>{f.removeAttribute('data-qs-upload-token');f.removeAttribute('data-qs-upload-path')})}
const initial=box.querySelector('.fill-item');
if(initial)bind(initial);
const add=document.getElementById('addFill');
if(add)add.onclick=()=>{const i=box.querySelectorAll('.fill-item').length;const d=initial.cloneNode(true);clearUploadState(d);d.querySelectorAll('input,textarea').forEach(x=>x.value='');d.querySelector('.option-list').innerHTML=`<input name="options[${i}][]" placeholder="Вариант 1 (необязательно)"><input name="options[${i}][]" placeholder="Вариант 2 (необязательно)">`;d.querySelector('.remove-row').style.display='inline-flex';const span=d.querySelector('.blank-preview span');if(span)span.textContent='';box.appendChild(d);bind(d);renumber()};
const importBtn=document.getElementById('fillImportBtn');
if(importBtn)importBtn.addEventListener('click',()=>{
 const input=document.getElementById('fillImportText'),status=document.getElementById('fillImportStatus');
 const lines=input.value.split(/\r\n?|\n/).map((text,index)=>({text:text.trim(),line:index+1})).filter(x=>x.text);
 const rows=[],errors=[];
 for(const entry of lines){
  const delimiter=entry.text.includes('|')?'|':'\t';
  const parts=entry.text.split(delimiter).map(x=>x.trim());
  if(parts.length<2||!parts[0]||!parts[1]){errors.push(entry.line);continue}
  let sentence=parts[0],answer=parts[1];
  if(!sentence.includes('___')){
   const escaped=answer.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
   const pattern=new RegExp(escaped,'iu');
   const match=pattern.exec(sentence);
   if(match){
    const before=Array.from(sentence.slice(0,match.index)).pop()||'';
    const after=Array.from(sentence.slice(match.index+match[0].length))[0]||'';
    const isWordCharacter=char=>/[\p{L}\p{N}_]/u.test(char);
    sentence=!isWordCharacter(before)&&!isWordCharacter(after)
     ?sentence.slice(0,match.index)+'___'+sentence.slice(match.index+match[0].length)
     :sentence+' ___';
   }else sentence+=' ___';
  }
  const distractors=(parts[2]||'').split(/[,;]/).map(x=>x.trim()).filter(Boolean);
  const options=[...new Set([answer,...distractors])];
  rows.push({sentence,answer,options});
 }
 if(!rows.length){status.textContent='Не знайдено запитань. Формат: речення | правильна відповідь | варіанти через кому (або стовпці з таблиці).'+(errors.length?` Перевірте рядки: ${errors.join(', ')}.`:'');return}
 const template=box.querySelector('.fill-item');
 if(!template){status.textContent='Не знайдено форму запитання. Оновіть сторінку та повторіть спробу.';return}
 box.innerHTML='';
 rows.forEach((item,index)=>{
  const row=template.cloneNode(true);clearUploadState(row);
  row.querySelectorAll('input,textarea').forEach(el=>{el.value=''});
  row.querySelector('.item-head b').textContent='#'+(index+1);
  row.querySelector('.remove-row').style.display=index===0?'none':'inline-flex';
  row.querySelector('.sentence-input').value=item.sentence;
  row.querySelector('[name="correct_answer[]"]').value=item.answer;
  row.querySelector('[name="answer_mode[]"]').value=item.options.length>1?'choice':'type';
  const list=row.querySelector('.option-list');list.innerHTML='';
  item.options.forEach((option,i)=>{const el=document.createElement('input');el.name=`options[${index}][]`;el.placeholder='Вариант '+(i+1);el.value=option;list.appendChild(el)});
  box.appendChild(row);bind(row);
 });
 renumber();
 status.textContent=`Імпортовано запитань: ${rows.length}. Перевірте їх нижче й натисніть «Створити квіз».`+(errors.length?` Рядки з помилками пропущено: ${errors.join(', ')}.`:'');
});
})();
