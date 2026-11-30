/**
 * Chat staff — temps réel avec pièces jointes.
 *
 * Polling pour les nouveaux messages, indicateurs d'écriture,
 * liste des membres en ligne, accusés de lecture, upload d'images
 * (compressées en WebP côté serveur).
 */
'use strict';

(function () {
    const root = document.getElementById('staff-chat');
    if (!root) return;

    /* ── Config ─────────────────────────────────────────────────────────── */
    const POLL_MS       = 3000;
    const HEARTBEAT_MS  = 30000;
    const TYPING_TIMEOUT = 2000;
    const CSRF          = root.dataset.csrf;
    const userId        = parseInt(root.dataset.userId, 10);
    let   lastId        = parseInt(root.dataset.lastId, 10);
    const imageBase     = root.dataset.imageBase || '/moderation/chat/image';

    const $messages     = document.getElementById('messages');
    const $empty        = document.getElementById('chat-empty');
    const $onlineList   = document.getElementById('online-list');
    const $onlineCount  = document.getElementById('online-count');
    const $sidebarCount = document.getElementById('sidebar-count');
    const $typingInd    = document.getElementById('typing-indicator');
    const $form         = document.getElementById('chat-form');
    const $input        = document.getElementById('chat-input');
    const $send         = document.getElementById('chat-send');
    const $fileInput    = document.getElementById('chat-file');
    const $preview      = document.getElementById('chat-preview');

    let   selectedFile  = null;

    /* ── Helpers ────────────────────────────────────────────────────────── */
    function ajax(method, url, body) {
        const opts = {
            method,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        };
        if (body) {
            if (body instanceof FormData) {
                opts.body = body;
            } else {
                opts.headers['Content-Type'] = 'application/json';
                opts.body = JSON.stringify(body);
            }
        }
        return fetch(url, opts).then(r => r.json());
    }

    function post(url, data) {
        const fd = new FormData();
        fd.append('_token', CSRF);
        for (const [k, v] of Object.entries(data)) {
            fd.append(k, String(v));
        }
        return fetch(url, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd,
        }).then(r => r.json());
    }

    function escapeHtml(str) {
        const d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }

    function timeAgo(dateStr) {
        const now = new Date();
        const then = new Date(dateStr.replace(' ', 'T') + (dateStr.includes('+') ? '' : 'Z'));
        const diff = Math.floor((now - then) / 1000);
        if (diff < 60)   return "à l'instant";
        if (diff < 3600) return 'il y a ' + Math.floor(diff / 60) + ' min';
        if (diff < 86400) return 'il y a ' + Math.floor(diff / 3600) + ' h';
        return 'le ' + then.toLocaleDateString('fr-FR');
    }

    function scrollToBottom(smooth) {
        $messages.scrollTo({
            top: $messages.scrollHeight,
            behavior: smooth ? 'smooth' : 'instant',
        });
    }

    function isAtBottom() {
        return $messages.scrollTop + $messages.clientHeight >= $messages.scrollHeight - 60;
    }

    function getInitial(name) {
        return escapeHtml((name || '?').charAt(0).toUpperCase());
    }

    /* ── Couleur d'avatar basée sur le nom ──────────────────────────────── */
    const AVATAR_COLORS = [
        '#4f7cff', '#00d2b8', '#a06bff', '#ff6ec7', '#ff7849',
        '#3ddc84', '#ff4fa3', '#ff5f6d', '#00b8d9', '#ffd166',
    ];
    function avatarColor(name) {
        let h = 0;
        for (let i = 0; i < name.length; i++) {
            h = name.charCodeAt(i) + ((h << 5) - h);
        }
        return AVATAR_COLORS[Math.abs(h) % AVATAR_COLORS.length];
    }

    /* ── Rendu des images d'un message ──────────────────────────────────── */
    function renderImages(attachments) {
        if (!attachments || attachments.length === 0) return '';
        const imgs = attachments.map(a => {
            const url = imageBase + '/' + escapeHtml(a.filename);
            return `<a href="${url}" class="chat-msg__image-link" target="_blank" rel="noopener">
                <img class="chat-msg__image" src="${url}" alt="Image partagée" loading="lazy">
            </a>`;
        }).join('');
        return `<div class="chat-msg__images">${imgs}</div>`;
    }

    /* ── Rendu d'un message ─────────────────────────────────────────────── */
    function renderMessage(msg) {
        const isOwn = msg.author_id === userId;
        const color = avatarColor(msg.author_name);
        const hasText = msg.content && msg.content !== '📷';
        const text = hasText ? `<div class="chat-msg__text">${escapeHtml(msg.content).replace(/\n/g, '<br>')}</div>` : '';
        const images = renderImages(msg.attachments || []);

        return `<article class="chat-msg ${isOwn ? 'chat-msg--own' : ''}"
                         id="msg-${msg.id}" data-id="${msg.id}" data-author="${msg.author_id}">
            <div class="chat-msg__avatar">
                <span class="avatar" aria-hidden="true"
                      style="background-color:${color}">${getInitial(msg.author_name)}</span>
            </div>
            <div class="chat-msg__body">
                <header class="chat-msg__head">
                    <span class="chat-msg__author">${escapeHtml(msg.author_name)}</span>
                    <time class="chat-msg__time" datetime="${escapeHtml(msg.created_at || '')}">${timeAgo(msg.created_at || '')}</time>
                </header>
                ${text}
                ${images}
                ${isOwn ? `<span class="chat-msg__read" data-msg-id="${msg.id}"></span>` : ''}
            </div>
        </article>`;
    }

    /* ── Rendu sidebar en ligne ──────────────────────────────────────────── */
    function renderOnline(users) {
        const current = users.find(u => u.id === userId);
        const others = users.filter(u => u.id !== userId);

        let html = '';
        const renderUser = (u, isCurrent) => {
            const color = avatarColor(u.username);
            const typingClass = u.is_typing ? ' staff-chat__user--typing' : '';
            html += `<li class="staff-chat__user${typingClass}" data-user-id="${u.id}">
                <span class="staff-chat__user-dot${u.is_typing ? ' staff-chat__user-dot--typing' : ''}"></span>
                <span class="avatar avatar--sm" aria-hidden="true"
                      style="background-color:${color}">${getInitial(u.username)}</span>
                <span class="staff-chat__user-name">${escapeHtml(u.username)}${isCurrent ? ' <span class="staff-chat__you">(vous)</span>' : ''}</span>
                ${u.is_typing ? '<span class="staff-chat__user-typing">…</span>' : ''}
            </li>`;
        };

        if (current) renderUser(current, true);
        others.forEach(u => renderUser(u, false));

        $onlineList.innerHTML = html;
        const count = users.length;
        $onlineCount.textContent = count;
        $sidebarCount.textContent = count;
    }

    /* ── Indicateur d'écriture ──────────────────────────────────────────── */
    function renderTyping(typingUsers) {
        const others = typingUsers.filter(u => u.id !== userId);
        if (others.length === 0) {
            $typingInd.textContent = '';
            $typingInd.classList.remove('staff-chat__typing--visible');
            return;
        }

        const names = others.map(u => u.username);
        let text = '';
        if (names.length === 1) {
            text = names[0] + ' est en train d\'écrire';
        } else if (names.length === 2) {
            text = names[0] + ' et ' + names[1] + ' écrivent';
        } else {
            text = names.length + ' personnes écrivent';
        }

        $typingInd.textContent = text;
        $typingInd.classList.add('staff-chat__typing--visible');
    }

    /* ── Polling ────────────────────────────────────────────────────────── */
    let polling = true;

    function poll() {
        if (!polling) return;

        ajax('GET', root.dataset.pollUrl + '?after=' + lastId)
            .then(data => {
                if (data.messages && data.messages.length > 0) {
                    const wasAtBottom = isAtBottom();

                    if ($empty) $empty.remove();

                    const existingIds = new Set(
                        [...$messages.querySelectorAll('[data-id]')].map(el => el.dataset.id)
                    );

                    data.messages.forEach(msg => {
                        if (!existingIds.has(String(msg.id))) {
                            $messages.insertAdjacentHTML('beforeend', renderMessage(msg));
                            lastId = Math.max(lastId, msg.id);
                        }
                    });

                    if (wasAtBottom) scrollToBottom(true);
                }

                if (data.online) {
                    renderOnline(data.online);
                }

                if (data.typing) {
                    renderTyping(data.typing);
                }
            })
            .catch(() => {})
            .finally(() => {
                if (polling) setTimeout(poll, POLL_MS);
            });
    }

    /* ── Heartbeat (présence) ───────────────────────────────────────────── */
    function heartbeat() {
        post(root.dataset.typingUrl, { typing: false });
    }

    /* ── Preview fichier sélectionné ────────────────────────────────────── */
    function showPreview(file) {
        if (!file || !file.type.startsWith('image/')) return;
        selectedFile = file;

        const reader = new FileReader();
        reader.onload = function (e) {
            $preview.innerHTML = `<div class="staff-chat__preview-item">
                <img src="${e.target.result}" alt="Aperçu">
                <button type="button" class="staff-chat__preview-remove" id="preview-remove" aria-label="Retirer l'image">✕</button>
                <span class="staff-chat__preview-name">${escapeHtml(file.name)}</span>
            </div>`;
            $preview.hidden = false;

            const $remove = document.getElementById('preview-remove');
            if ($remove) {
                $remove.addEventListener('click', clearPreview);
            }
        };
        reader.readAsDataURL(file);
    }

    function clearPreview() {
        selectedFile = null;
        $preview.innerHTML = '';
        $preview.hidden = true;
        if ($fileInput) $fileInput.value = '';
    }

    /* ── Envoi de message ───────────────────────────────────────────────── */
    function sendMessage() {
        const content = $input.value.trim();
        if (!content && !selectedFile) return;

        // Optimistic UI : afficher le message immédiatement
        const tempId = 'tmp-' + Date.now();
        const now = new Date().toISOString().replace('T', ' ').slice(0, 19);

        // Preview local pour l'optimistic UI
        const tempAttachments = [];
        if (selectedFile) {
            tempAttachments.push({ filename: '__preview__' });
        }

        const $tmp = document.createElement('div');
        $tmp.innerHTML = renderMessage({
            id: tempId,
            author_id: userId,
            author_name: '…',
            content: content || '📷',
            created_at: now,
            attachments: [],
        });
        const $msg = $tmp.firstElementChild;
        $messages.appendChild($msg);

        // Si on a un fichier, ajouter un preview local
        if (selectedFile) {
            const $body = $msg.querySelector('.chat-msg__body');
            const reader = new FileReader();
            reader.onload = function (e) {
                const $imgDiv = document.createElement('div');
                $imgDiv.className = 'chat-msg__images';
                $imgDiv.innerHTML = `<img class="chat-msg__image chat-msg__image--loading" src="${e.target.result}" alt="Envoi en cours…">`;
                $body.appendChild($imgDiv);
            };
            reader.readAsDataURL(selectedFile);
        }

        scrollToBottom(true);
        $input.value = '';
        autoResize();

        // Préparer le FormData avec fichier + texte
        const fd = new FormData();
        fd.append('_token', CSRF);
        fd.append('content', content);
        if (selectedFile) {
            fd.append('attachment', selectedFile);
        }

        // Envoyer au serveur
        fetch(root.dataset.sendUrl, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd,
        })
            .then(r => r.json())
            .then(data => {
                if (data.id) {
                    // Remplacer le message temporaire par le définitif
                    $msg.id = 'msg-' + data.id;
                    $msg.dataset.id = data.id;

                    const $author = $msg.querySelector('.chat-msg__author');
                    if ($author && data.author_name) $author.textContent = data.author_name;

                    // Si on a une attachment confirmée, remplacer le preview
                    if (data.attachment && data.attachment.filename) {
                        const $oldImgs = $msg.querySelector('.chat-msg__images');
                        if ($oldImgs) $oldImgs.remove();

                        const $body = $msg.querySelector('.chat-msg__body');
                        const url = imageBase + '/' + data.attachment.filename;
                        const $imgDiv = document.createElement('div');
                        $imgDiv.className = 'chat-msg__images';
                        $imgDiv.innerHTML = `<a href="${url}" class="chat-msg__image-link" target="_blank" rel="noopener">
                            <img class="chat-msg__image" src="${url}" alt="Image partagée" loading="lazy">
                        </a>`;
                        $body.appendChild($imgDiv);
                    }

                    lastId = Math.max(lastId, data.id);
                }
            });

        clearPreview();
        sendTyping(false);
    }

    /* ── Suppression de message ─────────────────────────────────────────── */
    function deleteMessage(msgId) {
        post(root.dataset.deleteUrl + '/' + msgId + '/supprimer', {})
            .then(() => {
                const $el = document.getElementById('msg-' + msgId);
                if ($el) {
                    $el.classList.add('chat-msg--deleted');
                    setTimeout(() => $el.remove(), 300);
                }
            });
    }

    /* ── Typing indicator ───────────────────────────────────────────────── */
    let typingTimer = null;
    let isTyping = false;

    function sendTyping(typing) {
        if (typing === isTyping) return;
        isTyping = typing;
        post(root.dataset.typingUrl, { typing: typing ? '1' : '0' });
    }

    function onType() {
        sendTyping(true);
        clearTimeout(typingTimer);
        typingTimer = setTimeout(() => sendTyping(false), TYPING_TIMEOUT);
    }

    /* ── Resize auto du textarea ─────────────────────────────────────────── */
    function autoResize() {
        $input.style.height = 'auto';
        $input.style.height = Math.min($input.scrollHeight, 160) + 'px';
    }

    /* ── Accusés de lecture ─────────────────────────────────────────────── */
    function sendReadReceipt() {
        if (lastId > 0) {
            post(root.dataset.readUrl, { message_id: lastId });
        }
    }

    /* ── Initialisation ─────────────────────────────────────────────────── */
    scrollToBottom(false);
    setTimeout(poll, POLL_MS);
    heartbeat();
    setInterval(heartbeat, HEARTBEAT_MS);
    sendReadReceipt();

    // ── Événements ──────────────────────────────────────────────────────

    $form.addEventListener('submit', function (e) {
        e.preventDefault();
        sendMessage();
    });

    $input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });

    $input.addEventListener('input', function () {
        onType();
        autoResize();
    });

    // Sélection de fichier
    if ($fileInput) {
        $fileInput.addEventListener('change', function () {
            if (this.files && this.files[0]) {
                showPreview(this.files[0]);
            }
        });
    }

    // Drag & drop sur la zone de saisie
    const $inputMain = $form.querySelector('.staff-chat__input-main');
    if ($inputMain) {
        $inputMain.addEventListener('dragover', function (e) {
            e.preventDefault();
            $inputMain.classList.add('staff-chat__input-main--drag');
        });
        $inputMain.addEventListener('dragleave', function () {
            $inputMain.classList.remove('staff-chat__input-main--drag');
        });
        $inputMain.addEventListener('drop', function (e) {
            e.preventDefault();
            $inputMain.classList.remove('staff-chat__input-main--drag');
            if (e.dataTransfer.files && e.dataTransfer.files[0]) {
                showPreview(e.dataTransfer.files[0]);
            }
        });
    }

    // Coller une image
    $input.addEventListener('paste', function (e) {
        const items = e.clipboardData?.items;
        if (!items) return;
        for (const item of items) {
            if (item.type.startsWith('image/')) {
                const file = item.getAsFile();
                if (file) {
                    showPreview(file);
                    e.preventDefault();
                    break;
                }
            }
        }
    });

    // Scroll → accusé de lecture
    let readDebounce = null;
    $messages.addEventListener('scroll', function () {
        if (isAtBottom()) {
            clearTimeout(readDebounce);
            readDebounce = setTimeout(sendReadReceipt, 500);
        }
    });

    // Suppression de message (event delegation)
    $messages.addEventListener('click', function (e) {
        const $btn = e.target.closest('.chat-msg__delete');
        if ($btn && confirm('Supprimer ce message ?')) {
            deleteMessage($btn.dataset.msgId);
        }
    });

    $input.addEventListener('blur', function () {
        clearTimeout(typingTimer);
        sendTyping(false);
    });

    window.addEventListener('beforeunload', function () {
        sendTyping(false);
    });

    document.addEventListener('visibilitychange', function () {
        polling = !document.hidden;
        if (polling) {
            poll();
            heartbeat();
        }
    });

    /* ── Notes du staff (post-it) ────────────────────────────────────────── */
    const $noteForm = document.getElementById('note-form');
    const $notesList = document.getElementById('notes-list');
    const notesUrl = root.dataset.notesUrl || '/moderation/notes';

    if ($noteForm) {
        $noteForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData($noteForm);
            fetch(notesUrl, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd,
            })
                .then(r => r.json())
                .then(data => {
                    if (data.ok && data.note) {
                        const n = data.note;
                        const li = document.createElement('li');
                        li.className = 'staff-note staff-note--' + (n.color || 'default');
                        li.dataset.id = n.id;
                        li.innerHTML = `
                            <a href="/moderation/notes/${n.id}" class="staff-note__link">
                                <h3 class="staff-note__title">${escapeHtml(n.title)}</h3>
                                <p class="staff-note__preview">${escapeHtml((n.content || '').slice(0, 120))}</p>
                                <p class="staff-note__meta">${escapeHtml(n.author_name || 'Inconnu')} · à l'instant</p>
                            </a>
                            <button class="staff-note__delete" type="button"
                                    data-note-id="${n.id}" aria-label="Supprimer">✕</button>
                        `;
                        $notesList.insertBefore(li, $notesList.firstChild);
                        $noteForm.reset();
                    }
                })
                .catch(() => {});
        });
    }

    if ($notesList) {
        $notesList.addEventListener('click', function (e) {
            const $btn = e.target.closest('.staff-note__delete');
            if ($btn) {
                e.preventDefault();
                const noteId = $btn.dataset.noteId;
                if (!confirm('Supprimer cette note ?')) return;

                const fd = new FormData();
                fd.append('_token', CSRF);
                fetch(notesUrl + '/' + noteId + '/supprimer', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd,
                })
                    .then(r => r.json())
                    .then(() => {
                        const $li = $btn.closest('.staff-note');
                        if ($li) {
                            $li.classList.add('chat-msg--deleted');
                            setTimeout(() => $li.remove(), 300);
                        }
                    })
                    .catch(() => {});
            }
        });
    }
})();
