/**
 * Mise à jour dynamique de la description du rôle sélectionné.
 */
document.addEventListener('DOMContentLoaded', () => {
    const select = document.getElementById('champ-role');
    const description = document.getElementById('role-description');

    if (!select || !description) {
        return;
    }

    const update = () => {
        const option = select.options[select.selectedIndex];
        if (option) {
            description.textContent = option.dataset.description || option.textContent || '';
        }
    };

    select.addEventListener('change', update);
});
