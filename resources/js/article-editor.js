import {
    Alignment,
    Autoformat,
    BlockQuote,
    Bold,
    ClassicEditor,
    Code,
    CodeBlock,
    Essentials,
    FileRepository,
    Heading,
    HorizontalLine,
    Image,
    ImageCaption,
    ImageResize,
    ImageStyle,
    ImageToolbar,
    ImageUpload,
    Italic,
    Link,
    List,
    Markdown,
    Paragraph,
    Strikethrough,
    Table,
    TableToolbar,
    Undo,
} from 'ckeditor5';
import 'ckeditor5/ckeditor5.css';
import idTranslations from 'ckeditor5/translations/id.js';

const ALLOWED_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp'];
const MAX_IMAGE_BYTES = 2 * 1024 * 1024; // 2 MB
const BLOB_URL_REGEX = /blob:[^\s)"'>]+/g;

/**
 * Local-first CKEditor 5 upload adapter.
 * Images stay in browser memory as blob: preview URLs until the author explicitly clicks Save.
 * Zero network requests occur while typing, inserting, undoing, or deleting images.
 */
class DeferredLocalUploadAdapter {
    constructor(loader, pendingImages) {
        this.loader = loader;
        this.pendingImages = pendingImages;
    }

    async upload() {
        const file = await this.loader.file;

        if (!file) {
            throw new Error('Berkas gambar tidak ditemukan.');
        }

        if (!ALLOWED_IMAGE_TYPES.includes(file.type)) {
            throw new Error('Format gambar harus PNG, JPG, JPEG, atau WEBP (SVG tidak diizinkan).');
        }

        if (file.size > MAX_IMAGE_BYTES) {
            throw new Error('Ukuran gambar maksimal 2 MB.');
        }

        const blobUrl = URL.createObjectURL(file);
        this.pendingImages.set(blobUrl, file);

        return { default: blobUrl };
    }

    abort() {
        // Nothing to abort because no network upload occurs until Save.
    }
}

const ALLOWED_ALIGNMENTS = ['left', 'center', 'right', 'justify'];
const ALIGN_DIRECTIVE_REGEX = /^:::align-(left|center|right|justify)[ \t]*\r?\n([\s\S]*?)\r?\n:::[ \t]*$/gm;

/**
 * Extend CKEditor's Markdown GFM processor so safe text alignment directives
 * (:::align-center / :::align-right / :::align-justify) round-trip cleanly without storing raw HTML.
 */
const registerMarkdownAlignmentBridge = () => function (editor) {
    const processor = editor.data.processor;

    if (!processor || !processor._htmlDP || !processor._html2markdown || !processor._markdown2html) {
        return;
    }

    const originalToData = processor.toData.bind(processor);
    const originalToView = processor.toView.bind(processor);

    processor.toData = (viewFragment) => {
        const html = processor._htmlDP.toData(viewFragment);
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const children = Array.from(doc.body.children);

        if (children.length === 0) {
            return originalToData(viewFragment);
        }

        const blocks = [];

        children.forEach((child) => {
            const align = String(child.style?.textAlign ?? '').toLowerCase().trim();
            const md = processor._html2markdown.parse(child.outerHTML).trim();

            if (md === '') {
                return;
            }

            if (ALLOWED_ALIGNMENTS.includes(align) && align !== 'left') {
                blocks.push(`:::align-${align}\n${md}\n:::`);
            } else {
                blocks.push(md);
            }
        });

        return blocks.join('\n\n');
    };

    processor.toView = (data) => {
        const source = String(data ?? '');

        if (!source.includes(':::align-')) {
            return originalToView(source);
        }

        const htmlParts = [];
        let lastIndex = 0;
        let match;

        ALIGN_DIRECTIVE_REGEX.lastIndex = 0;
        while ((match = ALIGN_DIRECTIVE_REGEX.exec(source)) !== null) {
            if (match.index > lastIndex) {
                const before = source.slice(lastIndex, match.index).trim();
                if (before !== '') {
                    htmlParts.push(processor._markdown2html.parse(before));
                }
            }

            const align = match[1].toLowerCase();
            const inner = match[2];
            const innerHtml = processor._markdown2html.parse(inner);
            const doc = new DOMParser().parseFromString(innerHtml, 'text/html');

            Array.from(doc.body.children).forEach((el) => {
                el.style.textAlign = align;
            });

            htmlParts.push(doc.body.innerHTML);
            lastIndex = ALIGN_DIRECTIVE_REGEX.lastIndex;
        }

        if (lastIndex < source.length) {
            const tail = source.slice(lastIndex).trim();
            if (tail !== '') {
                htmlParts.push(processor._markdown2html.parse(tail));
            }
        }

        return processor._htmlDP.toView(htmlParts.join('\n'));
    };
};

const registerDeferredUploadPlugin = (pendingImages) => function (editor) {
    editor.plugins.get('FileRepository').createUploadAdapter = (loader) => (
        new DeferredLocalUploadAdapter(loader, pendingImages)
    );
};

window.articleEditor = (wire, config = {}) => {
    let editorInstance = null;
    let destroyed = false;

    const pendingImages = new Map();
    const uploadUrl = config.uploadUrl ?? '/khabib/article-media';
    const csrfToken = config.csrfToken
        ?? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        ?? '';

    const revokeAllPendingBlobs = () => {
        pendingImages.forEach((_file, blobUrl) => URL.revokeObjectURL(blobUrl));
        pendingImages.clear();
    };

    const uploadSingleImage = async (file) => {
        const formData = new FormData();
        formData.append('upload', file);

        const response = await fetch(uploadUrl, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                Accept: 'application/json',
            },
            body: formData,
            credentials: 'same-origin',
        });

        let payload = {};
        try {
            payload = await response.json();
        } catch {
            // Fall through to clean error message below.
        }

        if (!response.ok || !payload.url) {
            const firstValidationError = payload?.errors?.upload?.[0];
            const message = payload?.error?.message
                ?? firstValidationError
                ?? payload?.message
                ?? 'Gagal mengunggah gambar ke server.';
            throw new Error(message);
        }

        return payload;
    };

    const notifyError = (message) => {
        if (typeof window.Swal?.fire === 'function') {
            window.dispatchEvent(new CustomEvent('swal-notify', {
                detail: {
                    icon: 'error',
                    title: 'Upload Gambar Gagal',
                    text: message,
                },
            }));
        } else {
            window.alert(message);
        }
    };

    return {
        tab: 'visual',
        isUploadingImages: false,
        isSaving: false,

        async init() {
            const host = this.$refs.ckeditorHost;
            if (!host) return;

            try {
                editorInstance = await ClassicEditor.create(host, {
                    licenseKey: 'GPL',
                    language: 'id',
                    translations: [idTranslations],
                    placeholder: 'Tulis isi artikel di sini...',
                    plugins: [
                        Essentials,
                        Paragraph,
                        Heading,
                        Alignment,
                        Autoformat,
                        Undo,
                        Bold,
                        Italic,
                        Strikethrough,
                        Code,
                        Link,
                        List,
                        BlockQuote,
                        CodeBlock,
                        HorizontalLine,
                        Table,
                        TableToolbar,
                        Image,
                        ImageToolbar,
                        ImageCaption,
                        ImageStyle,
                        ImageResize,
                        ImageUpload,
                        FileRepository,
                        Markdown,
                    ],
                    extraPlugins: [
                        registerDeferredUploadPlugin(pendingImages),
                        registerMarkdownAlignmentBridge(),
                    ],
                    toolbar: {
                        items: [
                            'undo', 'redo',
                            '|',
                            'heading',
                            '|',
                            'bold', 'italic', 'strikethrough', 'code',
                            '|',
                            'alignment',
                            '|',
                            'link', 'uploadImage', 'insertTable', 'blockQuote', 'codeBlock', 'horizontalLine',
                            '|',
                            'bulletedList', 'numberedList',
                        ],
                        shouldNotGroupWhenFull: false,
                    },
                    alignment: {
                        options: ['left', 'center', 'right', 'justify'],
                    },
                    heading: {
                        options: [
                            { model: 'paragraph', title: 'Paragraf', class: 'ck-heading_paragraph' },
                            { model: 'heading2', view: 'h2', title: 'Subjudul (H2)', class: 'ck-heading_heading2' },
                            { model: 'heading3', view: 'h3', title: 'Subbagian (H3)', class: 'ck-heading_heading3' },
                        ],
                    },
                    image: {
                        toolbar: [
                            'imageTextAlternative',
                            'toggleImageCaption',
                            '|',
                            'imageStyle:inline',
                            'imageStyle:block',
                            'imageStyle:side',
                        ],
                        upload: {
                            types: ['png', 'jpeg', 'webp'],
                        },
                    },
                    table: {
                        contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells'],
                    },
                    link: {
                        addTargetToExternalLinks: true,
                        defaultProtocol: 'https://',
                    },
                    initialData: wire.content ?? '',
                });

                if (destroyed) {
                    await editorInstance.destroy();
                    editorInstance = null;
                    return;
                }

                const cleanupBeforeNavigate = () => this.destroyEditor();
                document.addEventListener('livewire:navigating', cleanupBeforeNavigate, { once: true });
            } catch (error) {
                console.error('Gagal menginisialisasi CKEditor:', error);
            }
        },

        currentMarkdown() {
            if (this.tab === 'markdown' && this.$refs.contentEditor) {
                return this.$refs.contentEditor.value;
            }

            if (editorInstance) {
                return editorInstance.getData();
            }

            return wire.content ?? '';
        },

        async switchTab(nextTab) {
            if (nextTab === this.tab) return;

            const latest = this.currentMarkdown();
            this.tab = nextTab;

            if (nextTab === 'markdown') {
                if (this.$refs.contentEditor) {
                    this.$refs.contentEditor.value = latest;
                }
                wire.set('content', latest, false);
                return;
            }

            if (nextTab === 'visual') {
                if (editorInstance && editorInstance.getData() !== latest) {
                    editorInstance.setData(latest);
                }
                wire.set('content', latest, false);
                return;
            }

            if (nextTab === 'preview') {
                wire.set('content', latest, false);
                await wire.switchEditorTab('preview');
            }
        },

        async handleSaveSubmit() {
            if (this.isUploadingImages || this.isSaving) return;

            this.isSaving = true;

            try {
                let markdown = this.currentMarkdown();
                const blobMatches = Array.from(new Set(markdown.match(BLOB_URL_REGEX) ?? []));
                const activeUploads = blobMatches
                    .map((blobUrl) => ({ blobUrl, file: pendingImages.get(blobUrl) }))
                    .filter((entry) => Boolean(entry.file));

                // Upload only images that are still referenced in the article content at save time.
                if (activeUploads.length > 0) {
                    this.isUploadingImages = true;
                    const uploadedFilenames = [];

                    try {
                        for (const { blobUrl, file } of activeUploads) {
                            const result = await uploadSingleImage(file);
                            markdown = markdown.split(blobUrl).join(result.url);
                            URL.revokeObjectURL(blobUrl);
                            pendingImages.delete(blobUrl);
                            if (result.filename) {
                                uploadedFilenames.push(result.filename);
                            }
                        }

                        // Keep editor in sync with real server URLs so failed form validation does not re-upload.
                        if (editorInstance) {
                            editorInstance.setData(markdown);
                        }
                        if (this.$refs.contentEditor) {
                            this.$refs.contentEditor.value = markdown;
                        }

                        for (const filename of uploadedFilenames) {
                            await wire.registerUploadedInlineImage(filename);
                        }
                    } catch (error) {
                        notifyError(error?.message ?? 'Gagal mengunggah gambar ke server.');
                        return;
                    } finally {
                        this.isUploadingImages = false;
                    }
                }

                // Guard against any stale unresolvable blob: URLs left behind.
                const leftoverBlobs = markdown.match(BLOB_URL_REGEX) ?? [];
                if (leftoverBlobs.length > 0) {
                    notifyError('Ada gambar sementara yang tidak dapat diunggah. Hapus lalu sisipkan ulang gambar tersebut.');
                    return;
                }

                wire.set('content', markdown, false);
                await wire.save();
            } finally {
                this.isSaving = false;
            }
        },

        resetEditor() {
            revokeAllPendingBlobs();
            if (this.$refs.contentEditor) {
                this.$refs.contentEditor.value = '';
            }
            if (!editorInstance) return;
            editorInstance.setData('');
        },

        async destroyEditor() {
            destroyed = true;
            revokeAllPendingBlobs();
            if (!editorInstance) return;
            const instance = editorInstance;
            editorInstance = null;
            try {
                await instance.destroy();
            } catch {
                // Ignore errors if DOM node was already removed during navigation.
            }
        },

        destroy() {
            this.destroyEditor();
        },
    };
};
