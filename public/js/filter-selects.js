document.querySelectorAll('form[data-auto-filter]').forEach(form => {
    form.addEventListener('change', event => {
        if (event.target.matches('select')) form.requestSubmit();
    });
});
