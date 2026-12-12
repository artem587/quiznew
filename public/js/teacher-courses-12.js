(function () {
    const search = document.getElementById('teacherCourseSearch');
    const grid = document.getElementById('teacherCoursesGrid');
    const count = document.getElementById('teacherCourseCount');
    const noResults = document.getElementById('teacherCourseNoResults');

    if (search && grid) {
        const cards = Array.from(
            grid.querySelectorAll('.teacher-course-card')
        );

        function filterCourses() {
            const query = search.value.trim().toLowerCase();
            let visible = 0;

            cards.forEach(card => {
                const title = card.dataset.courseTitle || '';
                const show = !query || title.includes(query);

                card.hidden = !show;

                if (show) visible++;
            });

            if (count) count.textContent = visible;
            if (noResults) noResults.classList.toggle('is-visible', visible === 0);
        }

        search.addEventListener('input', filterCourses);
    }


    const modal = document.getElementById('teacherDeleteModal');
    const modalName = document.getElementById('teacherDeleteCourseName');
    const confirmButton = document.getElementById('teacherDeleteConfirm');

    let pendingForm = null;

    function closeDeleteModal() {
        if (!modal) return;

        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        pendingForm = null;
    }

    document.querySelectorAll('[data-course-delete]').forEach(form => {
        form.addEventListener('submit', function (event) {
            event.preventDefault();

            pendingForm = form;

            if (modalName) {
                modalName.textContent =
                    form.dataset.courseName || 'цей курс';
            }

            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
        });
    });

    document.querySelectorAll('[data-delete-close]').forEach(button => {
        button.addEventListener('click', closeDeleteModal);
    });

    if (confirmButton) {
        confirmButton.addEventListener('click', function () {
            if (pendingForm) {
                HTMLFormElement.prototype.submit.call(pendingForm);
            }
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeDeleteModal();
        }
    });

    document.addEventListener('click', function (event) {
        document.querySelectorAll('.teacher-course-card.is-menu-open').forEach(card => {
            if (!card.contains(event.target)) {
                card.classList.remove('is-menu-open');
            }
        });
    });
})();
