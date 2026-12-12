(()=>{
 'use strict';
 const form=document.getElementById('quizForm');
 const steps=[...document.querySelectorAll('.step-question')];
 if(!form||!steps.length)return;
 const checkUrl=form.dataset.checkUrl||'';
 const quizId=Number(form.dataset.quizId||0);
 const checkMode=form.dataset.checkMode||'quiz';
 const csrf=form.querySelector('[name="csrf"]')?.value||'';
 let cur=0;
 const selected=s=>s.querySelector('input[type="radio"]:checked');
 function update(s){const check=s.querySelector('[data-check-answer]');if(check&&!s.dataset.checked)check.disabled=!selected(s);}
 function show(i){cur=Math.max(0,Math.min(i,steps.length-1));steps.forEach((s,n)=>s.hidden=n!==cur);window.scrollTo({top:0,behavior:'smooth'});update(steps[cur]);}
 async function check(s){
   const button=s.querySelector('[data-check-answer]'),feedback=s.querySelector('[data-check-feedback]'),choice=selected(s);
   if(!choice){if(feedback)feedback.textContent='Оберіть відповідь.';return;}
   if(!checkUrl){if(feedback)feedback.textContent='Не вдалося підключити перевірку.';return;}
   button.disabled=true;button.textContent='Перевіряємо…';
   const fd=new FormData();fd.append('csrf',csrf);fd.append('mode',checkMode);fd.append('quiz_id',String(quizId));fd.append('item_id',s.dataset.questionId||'0');fd.append('answer',choice.value);
   try{
     const response=await fetch(checkUrl,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});
     const result=await response.json();if(!response.ok||!result.ok)throw new Error(result.error||'Перевірка не вдалася');
     s.dataset.checked='1';s.dataset.correct=result.correct?'1':'0';
     if(feedback){feedback.classList.remove('is-correct','is-wrong');feedback.classList.add(result.correct?'is-correct':'is-wrong');feedback.textContent=result.correct?'✓ Правильно!':'✕ Неправильно. Правильна відповідь: '+result.correct_answer;}
     s.querySelectorAll('input[type="radio"]').forEach(x=>x.disabled=true);
     const hidden=document.createElement('input');hidden.type='hidden';hidden.name=choice.name;hidden.value=choice.value;s.appendChild(hidden);
     button.textContent='Перевірено';
     const next=s.querySelector('.nextBtn,.finish-question-btn');if(next)next.disabled=false;
   }catch(error){button.disabled=false;button.textContent='✓ Перевірити результат';if(feedback)feedback.textContent=error.message;}
 }
 steps.forEach((s,i)=>{
   s.querySelectorAll('input[type="radio"]').forEach(r=>r.addEventListener('change',()=>update(s)));
   s.querySelector('[data-check-answer]')?.addEventListener('click',()=>check(s));
   s.querySelector('.nextBtn')?.addEventListener('click',()=>{if(s.dataset.checked==='1')show(i+1)});
   s.querySelector('.prevBtn')?.addEventListener('click',()=>show(i-1));
 });
 form.addEventListener('submit',e=>{const early=e.submitter?.name==='finish_early';if(!early&&steps.some(s=>s.dataset.checked!=='1')){e.preventDefault();alert('Сначала проверьте каждый вопрос кнопкой «Перевірити результат».');}});
 show(0);
})();
