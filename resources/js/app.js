const menuButton = document.getElementById('menu-button');
const sections = document.getElementById('sections');

function toggleMenu(open) {
    sections.classList.toggle('is-open', open);
    menuButton.setAttribute('aria-expanded', String(open));
    menuButton.textContent = open ? 'Закрыть' : 'Меню';
}

menuButton?.addEventListener('click', () => toggleMenu(!sections.classList.contains('is-open')));
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && sections?.classList.contains('is-open')) {
        toggleMenu(false);
        menuButton.focus();
    }
});
