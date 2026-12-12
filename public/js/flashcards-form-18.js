let ci=0;
function addCard(){
 const i=ci++,d=document.createElement('div');d.className='card grid2 card-builder';
 d.innerHTML=`<input type="hidden" name="flashcard_id[]" value="0"><div class="stack"><label>Лицьова сторона<textarea name="front[${i}]" placeholder="Текст необов’язковий, можна додати лише зображення"></textarea></label><label>Зображення лицьової з комп’ютера<input type="file" name="front_image_${i}" accept="image/*"></label><label>Або URL зображення<input type="url" name="front_image_url[${i}]" placeholder="https://..."></label></div><div class="stack"><label>Зворотна сторона<textarea name="back[${i}]" placeholder="Текст необов’язковий, можна додати лише зображення"></textarea></label><label>Зображення зворотної з комп’ютера<input type="file" name="back_image_${i}" accept="image/*"></label><label>Або URL зображення<input type="url" name="back_image_url[${i}]" placeholder="https://..."></label></div><button type="button" class="icon-btn card-remove" onclick="this.closest('.card').remove()">×</button>`;
 document.getElementById('cards').appendChild(d);d.querySelector('textarea').focus();
}
addCard();
document.getElementById('importCards').addEventListener('click',()=>{
 const area=document.getElementById('cardsImport');
 const lines=area.value.split(/\r?\n/).map(x=>x.trim()).filter(Boolean);let added=0;
 const separator=/\s+[-‐‑‒–—―−]\s+/u;
 lines.forEach(line=>{
  const matches=[...line.matchAll(new RegExp(separator.source,'gu'))];
  let match=matches.length?matches[matches.length-1]:null;
  if(!match){
   const index=line.search(/[-‐‑‒–—―−]/u);
   if(index<=0)return;
   match={index,0:line[index],length:1};
  }
  const front=line.slice(0,match.index).trim(),back=line.slice(match.index+match[0].length).trim();
  if(!front||!back)return;
  addCard();const cards=[...document.querySelectorAll('#cards .card-builder')];const card=cards[cards.length-1];const ta=card.querySelectorAll('textarea');ta[0].value=front;ta[1].value=back;added++;
 });
 if(added){area.value='';area.focus();}else if(lines.length)alert('Не знайдено формат «лицьова сторона — зворотна сторона».');
});
