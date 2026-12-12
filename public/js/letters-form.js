(() => {
  'use strict';
  const root = document.getElementById('letterItems');
  const add = document.getElementById('addLetterItem');
  if (!root || !add) return;
  let nextIndex = root.querySelectorAll('.letters-item-card').length;

  function updateNumbers() {
    root.querySelectorAll('.letters-item-card').forEach((card, index) => {
      card.dataset.index = String(index);
      card.querySelector('.letters-item-number').textContent = `ЗАВДАННЯ ${index + 1}`;
      const imageInput = card.querySelector('input[type="file"]');
      if (imageInput) imageInput.name = `letter_image_${index}`;
      const removeImage = card.querySelector('input[name^="remove_image["]');
      if (removeImage) removeImage.name = `remove_image[${index}]`;
    });
  }

  function addItem() {
    const index = nextIndex++;
    const card = document.createElement('article');
    card.className = 'card letters-item-card';
    card.dataset.index = String(index);
    card.innerHTML = `
      <div class="letters-item-head"><div><span class="letters-item-number"></span><strong>Слово або фраза</strong></div><button type="button" class="btn danger remove-letter-row" aria-label="Видалити завдання">✕</button></div>
      <input type="hidden" name="item_id[]" value=""><input type="hidden" name="existing_image[]" value="">
      <label>Підказка <span class="muted">(необов’язково)</span><textarea name="prompt[]" rows="2" placeholder="Например: A large grey animal with a trunk"></textarea></label>
      <label>Правильне слово або словосполучення<textarea name="correct_answer[]" rows="2" required placeholder="Например: elephant / solar system"></textarea></label>
      <div class="letters-image-fields"><label>Изображение-подсказка <span class="muted">(необов’язково)</span><input type="file" name="letter_image_${index}" accept="image/jpeg,image/png,image/webp,image/gif"></label><label>Або посилання на зображення<input type="url" name="image_url[]" placeholder="https://example.com/image.jpg"></label></div>`;
    root.appendChild(card);
    updateNumbers();
    card.querySelector('textarea[name="correct_answer[]"]').focus();
  }

  add.addEventListener('click', addItem);
  root.addEventListener('change', event => {
    const input = event.target;
    if (!input.matches('input[type="file"]')) return;
    const card = input.closest('.letters-item-card');
    let preview = card.querySelector('.letters-file-preview');
    if (preview && preview.dataset.previewUrl) URL.revokeObjectURL(preview.dataset.previewUrl);
    if (!input.files || !input.files[0]) {
      if (preview) preview.remove();
      return;
    }
    if (!preview) {
      preview = document.createElement('div');
      preview.className = 'letters-file-preview';
      preview.innerHTML = '<img alt="Попередній перегляд нового зображення"><span>Нове зображення</span>';
      card.querySelector('.letters-image-fields').insertAdjacentElement('afterend', preview);
    }
    const previewUrl = URL.createObjectURL(input.files[0]);
    preview.dataset.previewUrl = previewUrl;
    preview.querySelector('img').src = previewUrl;
  });
  root.addEventListener('click', event => {
    const remove = event.target.closest('.remove-letter-row');
    if (!remove) return;
    const cards = root.querySelectorAll('.letters-item-card');
    if (cards.length <= 1) {
      const card = cards[0];
      card.querySelectorAll('textarea,input[type="url"],input[type="file"]').forEach(field => { field.value = ''; });
      const hiddenId = card.querySelector('input[name="item_id[]"]'); if (hiddenId) hiddenId.value = '';
      const image = card.querySelector('.letters-existing-image'); if (image) image.remove();
      const preview = card.querySelector('.letters-file-preview');
      if (preview && preview.dataset.previewUrl) URL.revokeObjectURL(preview.dataset.previewUrl);
      if (preview) preview.remove();
      return;
    }
    const removedCard = remove.closest('.letters-item-card');
    const preview = removedCard.querySelector('.letters-file-preview');
    if (preview && preview.dataset.previewUrl) URL.revokeObjectURL(preview.dataset.previewUrl);
    removedCard.remove();
    updateNumbers();
  });
})();
