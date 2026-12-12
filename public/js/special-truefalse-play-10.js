(()=>{
 'use strict';
 const root=document.getElementById('truefalsePlay');
 if(!root)return;
 const csrf=document.querySelector('input[name="csrf"]')?.value||'';
 const url=root.dataset.checkUrl||'';
 const quizId=Number(root.dataset.quizId||0);
 root.querySelectorAll('.quiz-question[data-question-id]').forEach(card=>{
   let selected='';
   const buttons=[...card.querySelectorAll('.tf-btn')];
   const check=card.querySelector('.tf-check');
   const result=card.querySelector('.tf-result');
   buttons.forEach(button=>button.addEventListener('click',()=>{
     if(card.dataset.checked==='1')return;
     selected=button.dataset.value||'';
     buttons.forEach(b=>b.classList.toggle('selected',b===button));
     check.disabled=!selected;
   }));
   check?.addEventListener('click',async()=>{
     if(!selected||!url)return;
     check.disabled=true;check.textContent='Проверяем…';
     const fd=new FormData();fd.append('csrf',csrf);fd.append('mode','true_false');fd.append('quiz_id',String(quizId));fd.append('item_id',card.dataset.questionId);fd.append('answer',selected);
     try{
       const response=await fetch(url,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});
       const data=await response.json();if(!response.ok||!data.ok)throw new Error(data.error||'Не вдалося перевірити відповідь.');
       card.dataset.checked='1';result.hidden=false;result.classList.add(data.correct?'is-correct':'is-wrong');result.textContent=data.correct?'✓ Правильно!':'✕ Неправильно. Правильна відповідь: '+data.correct_answer;
       buttons.forEach(b=>b.disabled=true);check.textContent='Проверено';
     }catch(error){check.disabled=false;check.textContent='✓ Перевірити результат';result.hidden=false;result.textContent=error.message;}
   });
 });
})();
