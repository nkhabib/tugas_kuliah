const INLINE_IMAGE_SRC_REGEX = /^\/khabib\/article-media\/(inline-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:png|jpg|jpeg|webp))$/;

const isSafeUrl = (raw) => {
    const value = String(raw ?? '').trim();
    if (value === '') return false;
    if (value.startsWith('/') && !value.startsWith('//')) return true;
    return /^https?:\/\//i.test(value);
};

const sanitizeAlt = (raw) => {
    const cleaned = String(raw ?? '')
        .replace(/[\[\]\(\)\r\n\s]+/g, ' ')
        .trim();
    return cleaned !== '' ? cleaned : 'Gambar artikel';
};

const extractInlineFilename = (src) => {
    const match = String(src ?? '').trim().match(INLINE_IMAGE_SRC_REGEX);
    return match ? match[1] : null;
};

const escapeMarkdownText = (text) => String(text ?? '').replace(/\u00a0/g, ' ');

/**
 * Append inline Markdown runs (bold, italic, code, link, image) safely via DOM nodes (no innerHTML).
 */
const appendInlineNodes = (parent, text, onDeleteImage) => {
    const pattern = /(!\[([^\]]*)\]\(([^)\s]+)\)|\[([^\]]+)\]\(([^)\s]+)\)|\*\*([^*]+)\*\*|\*([^*\n]+)\*|`([^`\n]+)`)/g;
    let lastIndex = 0;
    let match;

    while ((match = pattern.exec(text)) !== null) {
        if (match.index > lastIndex) {
            parent.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
        }

        if (match[2] !== undefined && match[3] !== undefined) {
            // Image syntax: ![alt](src)
            const alt = sanitizeAlt(match[2]);
            const src = match[3].trim();
            if (isSafeUrl(src)) {
                parent.appendChild(createImageFigure({
                    url: src,
                    alt,
                    filename: extractInlineFilename(src),
                    onDelete: onDeleteImage,
                }));
            }
        } else if (match[4] !== undefined && match[5] !== undefined) {
            // Link syntax: [label](href)
            const label = match[4];
            const href = match[5].trim();
            if (isSafeUrl(href)) {
                const a = document.createElement('a');
                a.href = href;
                a.target = '_blank';
                a.rel = 'noopener noreferrer nofollow';
                a.textContent = label;
                parent.appendChild(a);
            } else {
                parent.appendChild(document.createTextNode(label));
            }
        } else if (match[6] !== undefined) {
            const strong = document.createElement('strong');
            strong.textContent = match[6];
            parent.appendChild(strong);
        } else if (match[7] !== undefined) {
            const em = document.createElement('em');
            em.textContent = match[7];
            parent.appendChild(em);
        } else if (match[8] !== undefined) {
            const code = document.createElement('code');
            code.textContent = match[8];
            parent.appendChild(code);
        }

        lastIndex = pattern.lastIndex;
    }

    if (lastIndex < text.length) {
        parent.appendChild(document.createTextNode(text.slice(lastIndex)));
    }
};

/**
 * Create a safe non-editable visual figure block for an inline image with a direct delete button.
 */
const createImageFigure = ({ url, alt, filename, onDelete }) => {
    const safeAlt = sanitizeAlt(alt);
    const figure = document.createElement('figure');
    figure.setAttribute('contenteditable', 'false');
    figure.className = 'article-editor-figure';
    figure.dataset.url = url;
    figure.dataset.alt = safeAlt;

    if (filename) {
        figure.dataset.inlineImage = filename;
    }

    const img = document.createElement('img');
    img.src = url;
    img.alt = safeAlt;
    img.loading = 'lazy';
    img.decoding = 'async';
    img.referrerPolicy = 'no-referrer';
    img.className = 'article-editor-img';

    const bar = document.createElement('figcaption');
    bar.className = 'article-editor-figcaption';

    const label = document.createElement('span');
    label.className = 'article-editor-caption-text';
    label.textContent = safeAlt;

    const actions = document.createElement('span');
    actions.className = 'article-editor-figure-actions';

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'article-editor-figure-delete';
    removeBtn.textContent = filename ? 'Hapus Gambar' : 'Hapus';
    removeBtn.setAttribute('aria-label', `Hapus gambar ${safeAlt}`);
    removeBtn.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        onDelete(figure, filename, safeAlt);
    });

    actions.appendChild(removeBtn);
    bar.appendChild(label);
    bar.appendChild(actions);

    figure.appendChild(img);
    figure.appendChild(bar);

    return figure;
};

/**
 * Populate a contenteditable root element from Markdown using safe DOM creation.
 */
const renderMarkdownToEditor = (root, markdown, onDeleteImage) => {
    root.replaceChildren();

    const normalized = String(markdown ?? '').replace(/\r\n/g, '\n');

    if (normalized.trim() === '') {
        const p = document.createElement('p');
        p.appendChild(document.createElement('br'));
        root.appendChild(p);
        return;
    }

    const blocks = normalized.split(/\n{2,}/);

    blocks.forEach((rawBlock) => {
        const block = rawBlock.trim();
        if (block === '') return;

        // Standalone image line
        const soloImg = block.match(/^!\[([^\]]*)\]\(([^)\s]+)\)$/);
        if (soloImg && isSafeUrl(soloImg[2])) {
            root.appendChild(createImageFigure({
                url: soloImg[2].trim(),
                alt: soloImg[1],
                filename: extractInlineFilename(soloImg[2]),
                onDelete: onDeleteImage,
            }));
            return;
        }

        if (/^---+$/.test(block)) {
            const hr = document.createElement('hr');
            root.appendChild(hr);
            return;
        }

        const h2 = block.match(/^##\s+([\s\S]+)$/);
        if (h2) {
            const el = document.createElement('h2');
            appendInlineNodes(el, h2[1].trim(), onDeleteImage);
            root.appendChild(el);
            return;
        }

        const h3 = block.match(/^###\s+([\s\S]+)$/);
        if (h3) {
            const el = document.createElement('h3');
            appendInlineNodes(el, h3[1].trim(), onDeleteImage);
            root.appendChild(el);
            return;
        }

        const lines = block.split('\n');

        if (lines.every((line) => /^[-*]\s+/.test(line.trim()))) {
            const ul = document.createElement('ul');
            lines.forEach((line) => {
                const li = document.createElement('li');
                appendInlineNodes(li, line.trim().replace(/^[-*]\s+/, ''), onDeleteImage);
                ul.appendChild(li);
            });
            root.appendChild(ul);
            return;
        }

        if (lines.every((line) => /^\d+\.\s+/.test(line.trim()))) {
            const ol = document.createElement('ol');
            lines.forEach((line) => {
                const li = document.createElement('li');
                appendInlineNodes(li, line.trim().replace(/^\d+\.\s+/, ''), onDeleteImage);
                ol.appendChild(li);
            });
            root.appendChild(ol);
            return;
        }

        if (lines.every((line) => /^>\s?/.test(line.trim()))) {
            const quote = document.createElement('blockquote');
            const joined = lines.map((line) => line.trim().replace(/^>\s?/, '')).join('\n');
            appendInlineNodes(quote, joined, onDeleteImage);
            root.appendChild(quote);
            return;
        }

        const p = document.createElement('p');
        lines.forEach((line, idx) => {
            if (idx > 0) p.appendChild(document.createElement('br'));
            appendInlineNodes(p, line, onDeleteImage);
        });
        root.appendChild(p);
    });

    // Ensure authors always have an editable line after a trailing image/divider.
    const last = root.lastElementChild;
    if (!last || ['FIGURE', 'HR'].includes(last.tagName)) {
        const p = document.createElement('p');
        p.appendChild(document.createElement('br'));
        root.appendChild(p);
    }
};

/**
 * Serialize inline DOM nodes back to Markdown.
 */
const serializeInline = (node) => {
    if (node.nodeType === Node.TEXT_NODE) {
        return escapeMarkdownText(node.textContent);
    }

    if (node.nodeType !== Node.ELEMENT_NODE) {
        return '';
    }

    const tag = node.tagName.toLowerCase();

    if (tag === 'br') return '\n';

    if (tag === 'figure' && node.dataset.url) {
        const src = node.dataset.url.trim();
        if (!isSafeUrl(src)) return '';
        return `\n\n![${sanitizeAlt(node.dataset.alt)}](${src})\n\n`;
    }

    if (tag === 'img') {
        const src = (node.getAttribute('src') ?? '').trim();
        if (!isSafeUrl(src)) return '';
        return `\n\n![${sanitizeAlt(node.getAttribute('alt'))}](${src})\n\n`;
    }

    const inner = Array.from(node.childNodes).map(serializeInline).join('');

    if (tag === 'strong' || tag === 'b') {
        return inner.trim() !== '' ? `**${inner}**` : '';
    }

    if (tag === 'em' || tag === 'i') {
        return inner.trim() !== '' ? `*${inner}*` : '';
    }

    if (tag === 'code') {
        return inner.trim() !== '' ? `\`${inner}\`` : '';
    }

    if (tag === 'a') {
        const href = (node.getAttribute('href') ?? '').trim();
        return isSafeUrl(href) && inner.trim() !== '' ? `[${inner}](${href})` : inner;
    }

    return inner;
};

/**
 * Serialize the contenteditable editor root cleanly back into Markdown.
 */
const serializeEditorToMarkdown = (root) => {
    const blocks = [];

    const pushText = (raw) => {
        const cleaned = raw.replace(/\n{3,}/g, '\n\n').trim();
        if (cleaned !== '') blocks.push(cleaned);
    };

    const visitBlock = (node) => {
        if (node.nodeType === Node.TEXT_NODE) {
            pushText(escapeMarkdownText(node.textContent));
            return;
        }

        if (node.nodeType !== Node.ELEMENT_NODE) return;

        const tag = node.tagName.toLowerCase();

        if (tag === 'figure' && node.dataset.url) {
            const src = node.dataset.url.trim();
            if (isSafeUrl(src)) {
                blocks.push(`![${sanitizeAlt(node.dataset.alt)}](${src})`);
            }
            return;
        }

        if (tag === 'img') {
            const src = (node.getAttribute('src') ?? '').trim();
            if (isSafeUrl(src)) {
                blocks.push(`![${sanitizeAlt(node.getAttribute('alt'))}](${src})`);
            }
            return;
        }

        if (tag === 'hr') {
            blocks.push('---');
            return;
        }

        if (tag === 'h1' || tag === 'h2') {
            const text = Array.from(node.childNodes).map(serializeInline).join('').trim();
            if (text !== '') blocks.push(`## ${text}`);
            return;
        }

        if (tag === 'h3' || tag === 'h4') {
            const text = Array.from(node.childNodes).map(serializeInline).join('').trim();
            if (text !== '') blocks.push(`### ${text}`);
            return;
        }

        if (tag === 'ul') {
            const items = Array.from(node.children)
                .filter((el) => el.tagName.toLowerCase() === 'li')
                .map((li) => Array.from(li.childNodes).map(serializeInline).join('').trim())
                .filter((text) => text !== '')
                .map((text) => `- ${text}`);
            if (items.length > 0) blocks.push(items.join('\n'));
            return;
        }

        if (tag === 'ol') {
            const items = Array.from(node.children)
                .filter((el) => el.tagName.toLowerCase() === 'li')
                .map((li) => Array.from(li.childNodes).map(serializeInline).join('').trim())
                .filter((text) => text !== '')
                .map((text, idx) => `${idx + 1}. ${text}`);
            if (items.length > 0) blocks.push(items.join('\n'));
            return;
        }

        if (tag === 'blockquote') {
            const text = Array.from(node.childNodes).map(serializeInline).join('').trim();
            if (text !== '') {
                blocks.push(text.split('\n').map((line) => `> ${line}`).join('\n'));
            }
            return;
        }

        // Paragraph, div, or other block containers may contain nested figures.
        const hasBlockChild = Array.from(node.children).some((child) =>
            ['figure', 'img', 'hr', 'h1', 'h2', 'h3', 'ul', 'ol', 'blockquote', 'p', 'div'].includes(child.tagName.toLowerCase())
        );

        if (hasBlockChild) {
            let buffer = '';
            Array.from(node.childNodes).forEach((child) => {
                if (child.nodeType === Node.ELEMENT_NODE && ['figure', 'img', 'hr', 'h1', 'h2', 'h3', 'ul', 'ol', 'blockquote', 'p', 'div'].includes(child.tagName.toLowerCase())) {
                    pushText(buffer);
                    buffer = '';
                    visitBlock(child);
                } else {
                    buffer += serializeInline(child);
                }
            });
            pushText(buffer);
            return;
        }

        pushText(Array.from(node.childNodes).map(serializeInline).join(''));
    };

    Array.from(root.childNodes).forEach(visitBlock);

    return blocks.join('\n\n').replace(/\n{3,}/g, '\n\n').trim();
};

/**
 * Register the reusable Alpine component for the visual/markdown article editor.
 */
window.articleEditor = (wire) => ({
    tab: wire.entangle('editorTab'),
    savedRange: null,
    lastCursorStart: null,
    lastCursorEnd: null,
    syncTimer: null,
    isEmpty: true,

    init() {
        const initial = wire.content ?? '';
        this.isEmpty = String(initial).trim() === '';
        this.$nextTick(() => {
            if (this.$refs.visualEditor) {
                renderMarkdownToEditor(this.$refs.visualEditor, initial, (figure, filename, alt) => {
                    this.confirmAndDeleteFigure(figure, filename, alt);
                });
            }
        });
    },

    switchTab(nextTab) {
        if (nextTab === this.tab) return;

        // Flush any pending visual edits to Markdown before switching tabs.
        if (this.tab === 'visual') {
            this.flushVisualSync();
        }

        this.tab = nextTab;

        if (nextTab === 'preview') {
            wire.switchEditorTab('preview');
            return;
        }

        if (nextTab === 'visual') {
            this.$nextTick(() => {
                if (this.$refs.visualEditor) {
                    renderMarkdownToEditor(this.$refs.visualEditor, wire.content ?? '', (figure, filename, alt) => {
                        this.confirmAndDeleteFigure(figure, filename, alt);
                    });
                    this.updateEmptyState();
                }
            });
        }
    },

    rememberSelection() {
        if (this.tab === 'visual' && this.$refs.visualEditor) {
            const sel = window.getSelection();
            if (sel && sel.rangeCount > 0) {
                const range = sel.getRangeAt(0);
                if (this.$refs.visualEditor.contains(range.commonAncestorContainer)) {
                    this.savedRange = range.cloneRange();
                }
            }
            return;
        }

        const el = this.$refs.contentEditor;
        if (!el) return;
        this.lastCursorStart = el.selectionStart ?? el.value.length;
        this.lastCursorEnd = el.selectionEnd ?? el.value.length;
    },

    openInlineImagePicker() {
        this.rememberSelection();
        wire.openInlineImageModal();
    },

    handleVisualInput() {
        this.updateEmptyState();
        clearTimeout(this.syncTimer);
        this.syncTimer = setTimeout(() => this.flushVisualSync(), 220);
    },

    flushVisualSync() {
        clearTimeout(this.syncTimer);
        const root = this.$refs.visualEditor;
        if (!root) return;
        const markdown = serializeEditorToMarkdown(root);
        this.isEmpty = markdown.trim() === '';
        if ((wire.content ?? '') !== markdown) {
            wire.set('content', markdown);
        }
    },

    updateEmptyState() {
        const root = this.$refs.visualEditor;
        if (!root) return;
        const hasFigure = root.querySelector('figure, img, hr') !== null;
        this.isEmpty = !hasFigure && root.textContent.trim() === '';
    },

    handleVisualPaste(event) {
        event.preventDefault();
        const plain = event.clipboardData?.getData('text/plain') ?? '';
        if (plain === '') return;

        const selection = window.getSelection();
        if (!selection || !selection.rangeCount) return;

        const range = selection.getRangeAt(0);
        range.deleteContents();
        const textNode = document.createTextNode(plain);
        range.insertNode(textNode);
        range.setStartAfter(textNode);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);

        this.handleVisualInput();
    },

    applyFormat(type) {
        if (this.tab === 'markdown') {
            const map = {
                h2: ['## ', '', 'Subjudul'],
                h3: ['### ', '', 'Bagian'],
                bold: ['**', '**', 'teks tebal'],
                italic: ['*', '*', 'teks miring'],
                ul: ['- ', '', 'Poin pertama'],
                ol: ['1. ', '', 'Langkah pertama'],
                quote: ['> ', '', 'Kutipan penting'],
                code: ['`', '`', 'kode'],
                link: ['[', '](https://example.com)', 'teks tautan'],
                hr: ['\n---\n', '', ''],
            };
            const args = map[type];
            if (args) this.insertMarkdown(...args);
            return;
        }

        const root = this.$refs.visualEditor;
        if (!root) return;
        root.focus();

        switch (type) {
            case 'h2':
                document.execCommand('formatBlock', false, '<h2>');
                break;
            case 'h3':
                document.execCommand('formatBlock', false, '<h3>');
                break;
            case 'bold':
                document.execCommand('bold', false);
                break;
            case 'italic':
                document.execCommand('italic', false);
                break;
            case 'ul':
                document.execCommand('insertUnorderedList', false);
                break;
            case 'ol':
                document.execCommand('insertOrderedList', false);
                break;
            case 'quote':
                document.execCommand('formatBlock', false, '<blockquote>');
                break;
            case 'hr':
                document.execCommand('insertHorizontalRule', false);
                break;
            case 'code': {
                const sel = window.getSelection();
                if (!sel || !sel.rangeCount) break;
                const range = sel.getRangeAt(0);
                const text = range.toString() || 'kode';
                const code = document.createElement('code');
                code.textContent = text;
                range.deleteContents();
                range.insertNode(code);
                range.setStartAfter(code);
                range.collapse(true);
                sel.removeAllRanges();
                sel.addRange(range);
                break;
            }
            case 'link': {
                const sel = window.getSelection();
                if (!sel || !sel.rangeCount) break;
                const range = sel.getRangeAt(0);
                const rawUrl = window.prompt('Masukkan URL tautan (https://...):', 'https://');
                if (!rawUrl || !isSafeUrl(rawUrl)) return;
                const a = document.createElement('a');
                a.href = rawUrl.trim();
                a.target = '_blank';
                a.rel = 'noopener noreferrer nofollow';
                a.textContent = range.toString() || rawUrl.trim();
                range.deleteContents();
                range.insertNode(a);
                range.setStartAfter(a);
                range.collapse(true);
                sel.removeAllRanges();
                sel.addRange(range);
                break;
            }
            default:
                break;
        }

        this.handleVisualInput();
    },

    insertMarkdown(before, after = '', placeholder = '') {
        const el = this.$refs.contentEditor;
        if (!el) return;
        const start = el.selectionStart ?? el.value.length;
        const end = el.selectionEnd ?? el.value.length;
        const selected = el.value.slice(start, end) || placeholder;
        const inserted = before + selected + after;
        const next = el.value.slice(0, start) + inserted + el.value.slice(end);
        wire.set('content', next);
        el.value = next;
        this.$nextTick(() => {
            el.focus();
            const cursorStart = start + before.length;
            el.setSelectionRange(cursorStart, cursorStart + selected.length);
        });
    },

    insertImagePayload(detail) {
        const { url, alt, filename, markdown } = detail ?? {};

        if (!url || !isSafeUrl(url)) return;

        // Always insert into Visual DOM if mounted.
        const root = this.$refs.visualEditor;
        if (root) {
            const figure = createImageFigure({
                url,
                alt,
                filename: filename ?? extractInlineFilename(url),
                onDelete: (fig, fn, caption) => this.confirmAndDeleteFigure(fig, fn, caption),
            });

            const afterP = document.createElement('p');
            afterP.appendChild(document.createElement('br'));

            let insertedAtCursor = false;
            if (this.tab === 'visual' && this.savedRange && root.contains(this.savedRange.commonAncestorContainer)) {
                let anchor = this.savedRange.startContainer;
                while (anchor && anchor.parentNode !== root) {
                    anchor = anchor.parentNode;
                }
                if (anchor && anchor.parentNode === root) {
                    const isEmptyParagraph = anchor.nodeType === Node.ELEMENT_NODE
                        && anchor.tagName === 'P'
                        && anchor.textContent.trim() === ''
                        && anchor.querySelector('img, figure') === null;

                    if (isEmptyParagraph) {
                        anchor.replaceWith(figure, afterP);
                    } else {
                        anchor.after(figure, afterP);
                    }
                    insertedAtCursor = true;
                }
            }

            if (!insertedAtCursor) {
                const last = root.lastElementChild;
                const lastEmpty = last && last.tagName === 'P' && last.textContent.trim() === '' && !last.querySelector('img, figure');
                if (lastEmpty) {
                    last.replaceWith(figure, afterP);
                } else {
                    root.appendChild(figure);
                    root.appendChild(afterP);
                }
            }

            this.savedRange = null;
            this.flushVisualSync();

            if (this.tab === 'visual') {
                this.$nextTick(() => {
                    const sel = window.getSelection();
                    const range = document.createRange();
                    range.setStart(afterP, 0);
                    range.collapse(true);
                    sel.removeAllRanges();
                    sel.addRange(range);
                    root.focus();
                    figure.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            }
        }

        // Also update Markdown textarea directly if author is on Markdown tab.
        if (this.tab === 'markdown') {
            const el = this.$refs.contentEditor;
            const current = el ? el.value : (wire.content ?? '');
            const start = (this.lastCursorStart !== null && this.lastCursorStart <= current.length) ? this.lastCursorStart : current.length;
            const end = (this.lastCursorEnd !== null && this.lastCursorEnd <= current.length) ? this.lastCursorEnd : start;
            const prefix = start > 0 && !current.slice(0, start).endsWith('\n\n') ? (current.slice(0, start).endsWith('\n') ? '\n' : '\n\n') : '';
            const suffix = end < current.length && !current.slice(end).startsWith('\n\n') ? (current.slice(end).startsWith('\n') ? '\n' : '\n\n') : '\n\n';
            const snippet = markdown ?? `![${sanitizeAlt(alt)}](${url})`;
            const next = current.slice(0, start) + prefix + snippet + suffix + current.slice(end);
            wire.set('content', next);
            if (el) {
                el.value = next;
                this.$nextTick(() => {
                    el.focus();
                    const pos = (current.slice(0, start) + prefix + snippet + suffix).length;
                    el.setSelectionRange(pos, pos);
                });
            }
        }

        this.lastCursorStart = null;
        this.lastCursorEnd = null;
    },

    async confirmAndDeleteFigure(figure, filename, alt) {
        const confirmFn = window.confirmDelete;
        const confirmed = typeof confirmFn === 'function'
            ? await confirmFn({
                title: 'Hapus gambar ini?',
                text: filename
                    ? `Gambar "${alt}" akan dihapus dari konten dan dari penyimpanan server.`
                    : `Referensi gambar "${alt}" akan dihapus dari konten.`,
                confirmText: 'Ya, Hapus',
            })
            : window.confirm(`Hapus gambar "${alt}"?`);

        if (!confirmed) return;

        figure.remove();
        this.flushVisualSync();

        if (filename) {
            wire.removeInlineImage(filename);
        }
    },

    resetEditor() {
        this.savedRange = null;
        this.lastCursorStart = null;
        this.lastCursorEnd = null;
        this.isEmpty = true;
        if (this.$refs.visualEditor) {
            renderMarkdownToEditor(this.$refs.visualEditor, '', (figure, filename, alt) => {
                this.confirmAndDeleteFigure(figure, filename, alt);
            });
        }
    },
});
