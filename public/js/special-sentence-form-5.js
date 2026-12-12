(()=>{const box=document.getElementById('sentenceItems'),add=document.getElementById('addSentence');let n=1;
// File inputs are numbered by row position so the server reads prompt[i], correct_sentence[i] and sentence_image_i together.
function renumber(){box.querySelectorAll('.sentence-item').forEach((r,i)=>r.querySelectorAll('input[type="file"]').forEach(f=>{f.name='sentence_image_'+i}))}
function row(){n++;const d=document.createElement('div');d.className='card sentence-item';d.innerHTML=`<input type="hidden" name="item_id[]" value=""><div class="item-head"><b>#${n}</b><button type="button" class="btn danger remove">🗑</button></div><label>Підказка <span class="muted">(необов’язково)</span><textarea name="prompt[]" placeholder="Необязательно: додайте пояснення для учня"></textarea></label><label>Правильне речення<textarea name="correct_sentence[]" required></textarea></label><label>Зображення з комп’ютера<input type="file" name="sentence_image_${n}" accept="image/*" data-max-bytes="8388608"></label>`;box.appendChild(d);renumber()}
add.onclick=row;
box.addEventListener('click',e=>{const item=e.target.closest('.sentence-item');if(e.target.closest('.remove')){item.remove();renumber()}});
renumber();
})();
