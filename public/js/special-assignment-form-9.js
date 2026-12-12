(() => {
  const type = document.getElementById('assignType');
  const content = document.getElementById('assignContent');
  const freeFields = document.getElementById('freeFields');
  const contentLabel = document.getElementById('assignContentLabel');
  const codeFields = document.getElementById('codeAssignmentFields');
  const freeHint = document.getElementById('freeAssignmentHint');
  const studentNote = document.getElementById('studentOptionalNote');
  const submit = document.getElementById('assignmentSubmit');

  if (!type || !content || !freeFields || !contentLabel) return;

  function updateForm() {
    const selectedType = type.value;
    const isProgramming = selectedType === 'programming';
    const isCustom = isProgramming || selectedType === 'free';
    let firstAvailable = null;

    Array.from(content.options).forEach((option) => {
      const visible = option.dataset.type === selectedType;
      option.hidden = !visible;
      option.disabled = !visible;
      if (visible && firstAvailable === null) firstAvailable = option.value;
    });

    freeFields.hidden = !isCustom;
    contentLabel.hidden = isCustom;
    content.required = !isCustom;
    if (firstAvailable !== null) content.value = firstAvailable;

    const title = freeFields.querySelector('[name="free_title"]');
    const instructions = freeFields.querySelector('[name="free_instructions"]');
    if (title) title.required = isCustom;
    if (instructions) instructions.required = isCustom;
    if (codeFields) codeFields.hidden = !isProgramming;
    if (freeHint) freeHint.hidden = isProgramming;
    if (studentNote) {
      studentNote.textContent = isProgramming
        ? 'Выберите учеников, которым будет назначена программа для решения в Code Lab.'
        : (selectedType === 'free'
          ? 'Выберите учеников, которым будет назначена вольная письменная работа.'
          : 'Оберіть хоча б одного учня, якому потрібно надіслати завдання.');
    }
    if (submit) submit.textContent = isProgramming
      ? 'Назначить задание по программированию'
      : (selectedType === 'free' ? 'Назначить вольное задание' : 'Назначить ученикам');
  }

  type.addEventListener('change', updateForm);
  updateForm();
})();
