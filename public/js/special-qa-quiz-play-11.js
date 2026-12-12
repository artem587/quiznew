(()=>{
  'use strict';
  const form=document.getElementById('qaPlayForm');
  if(!form)return;
  const cards=[...form.querySelectorAll('.qa-play-card')];
  const submit=form.querySelector('#qaSubmit');
  const csrf=form.querySelector('[name="csrf"]')?.value||'';
  const quizId=Number(form.dataset.quizId||0);
  const checkUrl=form.dataset.checkUrl||'';
  const updateSubmit=()=>{if(submit)submit.disabled=cards.some(card=>card.dataset.checked!=='1');};
  cards.forEach(card=>{
    const btn=card.querySelector('[data-check-question]');
    const feedback=card.querySelector('[data-check-feedback]');
    const selected=()=>card.querySelector('input[type="radio"]:checked');
    const radios=[...card.querySelectorAll('input[type="radio"]')];
    radios.forEach(radio=>radio.addEventListener('change',()=>{if(btn&&!card.dataset.checked)btn.disabled=!selected();}));
    if(btn)btn.disabled=!selected();
    btn?.addEventListener('click',async()=>{
      const choice=selected();
      if(!choice){feedback.textContent='Оберіть відповідь.';return;}
      btn.disabled=true;btn.textContent='Перевіряємо…';
      const fd=new FormData();
      fd.append('csrf',csrf);fd.append('mode','qa');fd.append('quiz_id',String(quizId));fd.append('item_id',card.dataset.questionId||'0');fd.append('answer',choice.value);
      try{
        const response=await fetch(checkUrl,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});
        const data=await response.json();
        if(!response.ok||!data.ok)throw new Error(data.error||'Не вдалося перевірити відповідь.');
        card.dataset.checked='1';
        feedback.classList.add(data.correct?'is-correct':'is-wrong');
        feedback.textContent=data.correct?'✓ Правильно':'✕ Неправильно. Правильна відповідь: '+data.correct_answer;
        radios.forEach(r=>r.disabled=true);
        const hidden=document.createElement('input');hidden.type='hidden';hidden.name=choice.name;hidden.value=choice.value;card.appendChild(hidden);
        btn.textContent='Перевірено';
        updateSubmit();
      }catch(error){btn.disabled=false;btn.textContent='✓ Перевірити результат';feedback.textContent=error.message;}
    });
  });
  form.addEventListener('submit',event=>{if(cards.some(card=>card.dataset.checked!=='1')){event.preventDefault();updateSubmit();}});
  updateSubmit();
})();
