const STEPS = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 };

/**
 * Makes a group of role="radio" buttons, each with its data-value, work as one: a click or the arrow
 * keys pick, and the tab key stops only once.
 */
export function radios(group, { value, pick }) {
    const options = [...group.querySelectorAll('[role="radio"]')];
    const paint = () => {
        const current = options.find((option) => option.dataset.value === value());
        options.forEach((option) => {
            option.classList.toggle('is-active', option === current);
            option.setAttribute('aria-checked', String(option === current));
            option.tabIndex = option === (current ?? options[0]) ? 0 : -1;
        });
    };
    const choose = (option) => {
        // Picking what is already shown would be an undo step that undoes nothing.
        if ('true' !== option.getAttribute('aria-checked')) {
            pick(option.dataset.value);
            paint();
        }
    };

    group.addEventListener('click', (event) => {
        const option = event.target.closest('[role="radio"]');
        if (option) {
            choose(option);
        }
    });
    group.addEventListener('keydown', (event) => {
        const index = options.indexOf(event.target);
        // With a modifier they are shortcuts of the editor or of the browser.
        if (-1 === index || event.shiftKey || event.ctrlKey || event.altKey || event.metaKey) {
            return;
        }
        const next = { Home: options[0], End: options.at(-1) }[event.key]
            ?? (STEPS[event.key] && options[(index + STEPS[event.key] + options.length) % options.length]);
        if (next) {
            event.preventDefault();
            choose(next);
            next.focus();
        }
    });
    paint();

    return group;
}
