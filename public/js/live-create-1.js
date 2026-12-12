(()=>{
 const root=document.getElementById('live-questions'),defaultTime=document.getElementById('live-default-time');
 function currentDefault(){return Math.max(5,Math.min(120,parseInt(defaultTime.value,10)||20));}
 function answerMarkup(i,count=4){
   return Array.from({length:count},(_,j)=>`<div class="live-answer"><input type="hidden" name="answer_id[${i}][]" value="0"><input name="answer[${i}][]" placeholder="Варіант ${j+1}" ${j<2?'required':''}><label class="radio"><input type="radio" name="correct[${i}]" value="${j}" ${j===0?'checked':''}> правильна</label><input class="live-answer-image-url" type="url" name="answer_image_url[${i}][]" placeholder="URL зображення"><input type="hidden" name="answer_image_clear[${i}][]" value="0"><label class="live-answer-image-upload">Файл<input type="file" name="answer_image_file_${i}_${j}" accept="image/*"></label><button type="button" class="icon-btn" data-remove-answer-image title="Прибрати зображення" hidden>⌫</button><button type="button" class="icon-btn" data-remove-a aria-label="Видалити відповідь">×</button></div>`).join('');
 }
 function renumber(){
   [...root.querySelectorAll('.live-question')].forEach((q,i)=>{
     q.dataset.q=i; const h=q.querySelector('h3'); if(h)h.textContent='Питання '+(i+1);
     q.querySelectorAll('textarea').forEach(x=>x.name=`prompt[${i}]`);
     q.querySelectorAll('input[name^="image_url"]').forEach(x=>x.name=`image_url[${i}]`);
     q.querySelectorAll('input[type="file"][name^="image_file_"]').forEach(x=>x.name=`image_file_${i}`);
     q.querySelectorAll('input[name^="time_limit"]').forEach(x=>x.name=`time_limit[${i}]`);
     q.querySelectorAll('.live-answer').forEach((answer,j)=>{
       const text=answer.querySelector('input[name^="answer["]');if(text)text.name=`answer[${i}][]`;
       const id=answer.querySelector('input[name^="answer_id["]');if(id)id.name=`answer_id[${i}][]`;
       const url=answer.querySelector('input[name^="answer_image_url["]');if(url)url.name=`answer_image_url[${i}][]`;
       const clear=answer.querySelector('input[name^="answer_image_clear["]');if(clear)clear.name=`answer_image_clear[${i}][]`;
       const file=answer.querySelector('input[type="file"]');if(file)file.name=`answer_image_file_${i}_${j}`;
       const radio=answer.querySelector('input[type="radio"]');if(radio){radio.name=`correct[${i}]`;radio.value=j;}
     });
   });
 }
 function ensureAnswers(q,count=4){const i=[...root.querySelectorAll('.live-question')].indexOf(q),list=q.querySelector('[data-answer-list]');if(list&&!list.children.length)list.innerHTML=answerMarkup(i,count);renumber();}
 function addQuestion(){
   const i=root.querySelectorAll('.live-question').length,t=currentDefault(),q=document.createElement('div');
   q.className='card live-question question-editor question-new';
   q.innerHTML=`<div class="section-title"><h3>Питання ${i+1}</h3><button type="button" class="btn danger" data-remove-q>🗑</button></div><label>Питання<textarea name="prompt[${i}]" required placeholder="Напишіть питання..."></textarea></label><div class="stack"><label>Картинка з інтернету <span class="muted">(необов'язково)</span><input name="image_url[${i}]" type="url" placeholder="https://example.com/image.jpg" inputmode="url"></label><label>Картинка з комп'ютера <span class="muted">(необов'язково)</span><input type="file" name="image_file_${i}" accept="image/*"></label></div><label>Час <span class="muted">(секунди)</span><input name="time_limit[${i}]" type="number" value="${t}" min="5" max="120"></label><div class="live-answers"><div class="section-title"><b>Варіанти відповіді</b><div class="actions"><button type="button" class="btn ghost small" data-generate-a>⚡ Згенерувати 4 блоки</button><button type="button" class="btn ghost small" data-add-a>＋ Відповідь</button></div></div><div class="live-answer-list" data-answer-list>${answerMarkup(i,4)}</div></div>`;
   root.appendChild(q);renumber();
 }
 root.querySelectorAll('.live-question').forEach(q=>ensureAnswers(q,4));
 root.addEventListener('click',e=>{
   const q=e.target.closest('.live-question');if(!q)return;
   if(e.target.closest('[data-remove-q]')){if(root.querySelectorAll('.live-question').length>1){q.remove();renumber();}return;}
   if(e.target.closest('[data-generate-a]')){q.querySelector('[data-answer-list]').innerHTML=answerMarkup([...root.querySelectorAll('.live-question')].indexOf(q),4);renumber();return;}
   if(e.target.closest('[data-add-a]')){const list=q.querySelector('[data-answer-list]'),n=list.querySelectorAll('.live-answer').length;if(n>=6){alert('Максимум 6 варіантів.');return;}const i=[...root.querySelectorAll('.live-question')].indexOf(q);list.insertAdjacentHTML('beforeend',answerMarkup(i,1));const r=list.lastElementChild.querySelector('input[type="radio"]');if(r)r.checked=false;renumber();return;}
   if(e.target.closest('[data-remove-answer-image]')){const row=e.target.closest('.live-answer');const preview=row?.querySelector('[data-live-answer-image-preview]');if(preview)preview.remove();const url=row?.querySelector('.live-answer-image-url');if(url)url.value='';const clear=row?.querySelector('input[name^="answer_image_clear["]');if(clear)clear.value='1';const remove=row?.querySelector('[data-remove-answer-image]');if(remove)remove.hidden=true;return;}
   if(e.target.closest('[data-remove-a]')){const list=q.querySelector('[data-answer-list]');if(list.querySelectorAll('.live-answer').length>2){e.target.closest('.live-answer').remove();renumber();}}
 });
 root.addEventListener('change',e=>{const row=e.target.closest('.live-answer');if(!row)return;if(e.target.matches('input[type="file"], .live-answer-image-url')){const clear=row.querySelector('input[name^="answer_image_clear["]');if(clear)clear.value='0';const remove=row.querySelector('[data-remove-answer-image]');if(remove)remove.hidden=false;}});
 document.getElementById('add-live-q').addEventListener('click',addQuestion);
 defaultTime.addEventListener('input',()=>{const t=currentDefault();root.querySelectorAll('input[name^="time_limit"]').forEach(x=>{if(x.dataset.manual!=='1')x.value=t;});});
 root.addEventListener('input',e=>{if(e.target.matches('input[name^="time_limit"]'))e.target.dataset.manual='1';});
 document.getElementById('live-builder').addEventListener('submit',e=>{
   let ok=true;root.querySelectorAll('.live-question').forEach(q=>{if([...q.querySelectorAll('.live-answer input:not([type="radio"])')].filter(x=>x.value.trim()).length<2)ok=false;});
   if(!ok){e.preventDefault();alert('У кожному питанні потрібно щонайменше 2 заповнені відповіді.');}
 });
})();
