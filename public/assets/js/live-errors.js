/**
 * Validation immédiate des formulaires.
 *
 * Branché par attribut : `data-live-errors` sur le formulaire. Les champs
 * gardent leurs contraintes HTML5 (required, minlength, maxlength, pattern,
 * min, max) ; ce script les fait parler pendant la saisie au lieu d'attendre
 * la soumission, et porte les erreurs du serveur dans les mêmes emplacements
 * que le composant field (`p.field__error`).
 *
 * Deux vérifications que HTML5 ne sait pas exprimer seul :
 *  - les paires `name` + `name_confirmation` (mot de passe, code secret) ;
 *  - les champs `data-force="password"` / `data-force="secret"`, dont le
 *    message d'erreur doit décrire la règle, pas la contrainte générique.
 */

const FORCE_RULES = {
    password: {
        minlength: (element) => {
            const minimum = Number(element.getAttribute('minlength')) || 12;

            return {
                valid: element.value.length >= minimum,
                message: `Au moins ${minimum} caractères, comme demandé lors de l'inscription.`,
            };
        },
    },
    secret: {
        digits: (element) => {
            const longueur = Number(element.getAttribute('maxlength')) || 8;

            return {
                valid: /^\d+$/.test(element.value) && element.value.length === longueur,
                message: `Exactement ${longueur} chiffres, aucun autre caractère.`,
            };
        },
    },
};

function fieldContainer(element) {
    return element.closest('.field');
}

function errorParagraph(field, message) {
    let error = field.querySelector(':scope > .field__error');

    if (error === null) {
        error = document.createElement('p');
        error.className = 'field__error';
        field.appendChild(error);
    }

    error.textContent = message;

    return error;
}

function clearError(field) {
    field.classList.remove('field--invalid');

    const error = field.querySelector(':scope > .field__error');

    if (error !== null) {
        error.remove();
    }
}

function nativeMessage(element) {
    // valueMissing, tooShort, tooLong, patternMismatch, rangeUnderflow,
    // rangeOverflow… Le message du navigateur est localisé et précis.
    return element.validationMessage;
}

/** Règle d'une paire `name` + `name_confirmation`. */
function confirmationMessage(element, name) {
    const source = element.form.elements.namedItem(name);

    if (source === null) {
        return null;
    }

    return {
        valid: element.value === source.value && element.value !== '',
        message: 'Les deux valeurs ne correspondent pas.',
    };
}

/** Message d'erreur détaillé d'un champ, null s'il est valide. */
function messageFor(element) {
    const force = element.dataset.force;

    if (force !== undefined && FORCE_RULES[force] !== undefined) {
        for (const rule of Object.values(FORCE_RULES[force])) {
            const result = rule(element);

            if (!result.valid) {
                return result.message;
            }
        }
    }

    if (element.value !== '' && !element.validity.valid) {
        return nativeMessage(element);
    }

    const name = element.name.replace(/_confirmation$/, '');

    if (name !== element.name) {
        const mismatch = confirmationMessage(element, name);

        if (mismatch !== null && !mismatch.valid) {
            return mismatch.message;
        }
    }

    return null;
}

/** Valide un champ et met à jour son état visuel. */
function validateField(element) {
    const field = fieldContainer(element);

    if (field === null) {
        return;
    }

    const message = messageFor(element);

    if (message === null) {
        clearError(field);

        return;
    }

    field.classList.add('field--invalid');
    errorParagraph(field, message);
}

export function initLiveErrors() {
    document.querySelectorAll('form[data-live-errors]').forEach((form) => {
        const fields = form.querySelectorAll('input, textarea, select');

        const check = (event) => {
            validateField(event.target);
        };

        fields.forEach((field) => {
            field.addEventListener('input', check);
            field.addEventListener('change', check);
        });

        form.addEventListener('submit', (event) => {
            let firstInvalid = null;

            fields.forEach((field) => {
                validateField(field);

                if (field.closest('.field')?.classList.contains('field--invalid') && firstInvalid === null) {
                    firstInvalid = field;
                }
            });

            if (firstInvalid !== null) {
                event.preventDefault();
                firstInvalid.focus();
                firstInvalid.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        });
    });
}
