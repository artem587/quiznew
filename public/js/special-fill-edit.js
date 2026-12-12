const t=document.querySelector('[name="sentence_template"]');document.querySelector('.speak').onclick=()=>{if(t.value&&speechSynthesis){speechSynthesis.cancel();speechSynthesis.speak(new SpeechSynthesisUtterance(t.value))}};document.querySelector('.gtranslate').onclick=()=>{if(t.value)window.open('https://translate.google.com/?sl=auto&tl=en&text='+encodeURIComponent(t.value)+'&op=translate','_blank')};

/* Add-answer control, previously loaded as special-fill-edit-6.js. */
document.getElementById('addOption')?.addEventListener('click',()=>{let x=document.createElement('input');x.name='option[]';x.placeholder='Новый вариант';document.querySelector('.options').appendChild(x)});
