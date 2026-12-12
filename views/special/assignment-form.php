<div class="section-title">
  <div>
    <span class="eyebrow">НАВЧАЛЬНИЙ КУРС</span>
    <h1>Призначити завдання</h1>
    <p class="muted">Оберіть формат завдання: програмування або вільна робота. В обох випадках учень зможе додати файли.</p>
  </div>
  <a class="btn ghost" href="<?=url('course/'.$courseId)?>">← Назад</a>
</div>

<form method="post" class="card form assignment-create-form">
  <input type="hidden" name="csrf" value="<?=csrf()?>">

  <label>Тип задания
    <select id="assignType" name="content_type" required>
      <?php foreach($labels as $key=>$label): ?>
        <option value="<?=e($key)?>" <?=(!empty($defaultCodeMode)&&$key==='programming')?'selected':''?>><?=e($label)?></option>
      <?php endforeach; ?>
    </select>
  </label>

  <label id="assignContentLabel">
    <span>Оберіть матеріал</span>
    <select id="assignContent" name="content_id">
      <?php foreach($assignItems as $x): ?>
        <option value="<?=$x['id']?>" data-type="<?=e($x['content_type'])?>"><?=e($labels[$x['content_type']]??$x['content_type'])?> — <?=e($x['title'])?></option>
      <?php endforeach; ?>
    </select>
  </label>

  <div id="freeFields" class="assignment-custom-fields" hidden>
    <label>Назва завдання
      <input name="free_title" maxlength="180" placeholder="Наприклад, створити програму або підготувати проєкт">
    </label>
    <label>Умова та опис роботи
      <textarea name="free_instructions" rows="5" placeholder="Опишіть, що має зробити учень"></textarea>
    </label>
    <div id="codeAssignmentFields" class="assignment-code-fields" hidden>
      <label>Язык программирования
        <select name="code_language" id="codeLanguage">
          <option value="python" selected>Python 3</option>
          <option value="javascript">JavaScript</option>
          <option value="c">C</option>
          <option value="cpp">C++</option>
          <option value="java">Java</option>
          <option value="html">HTML game (browser)</option>
        </select>
      </label>
      <label>Початковий код (необов’язково)
        <textarea name="code_starter_code" rows="8" spellcheck="false" placeholder="# Напишите начальную заготовку программы"></textarea>
      </label>
      <p class="notice" id="codeAssignmentHint">Учень отримає редактор Code Lab, зможе запускати програму, переглядати результат, зберігати чернетку, додавати файли й надсилати розв’язання на перевірку.</p>
    </div>
    <p class="muted" id="freeAssignmentHint">Учень надішле текстову відповідь і зможе додати один або кілька файлів.</p>
  </div>

  <div>
    <label>Ученики <small class="muted" id="studentOptionalNote">Оберіть хоча б одного учня, якому потрібно надіслати завдання.</small></label>
    <div class="student-select-list">
      <?php foreach($students as $st): ?>
        <label class="student-choice">
          <input type="checkbox" name="student_id[]" value="<?=$st['id']?>">
          <span><b><?=e($st['name'])?></b><small><?=e($st['email'])?></small></span>
        </label>
      <?php endforeach; ?>
    </div>
  </div>

  <label>Дедлайн<input name="due_at" type="datetime-local"></label>
  <label>Кількість спроб<input name="attempts_limit" type="number" min="1" placeholder="Не обмежувати"></label>
  <button class="btn primary" id="assignmentSubmit" type="submit">Призначити учням</button>
</form>

<noscript><p class="notice">Щоб створити призначення, увімкніть JavaScript для перемикання типів завдань.</p></noscript>
<script defer src="<?=e(base_url().'/public/js/special-assignment-form-9.js?v=2')?>"></script>
