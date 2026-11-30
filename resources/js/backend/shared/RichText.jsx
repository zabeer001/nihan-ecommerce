import React, { useEffect, useState, useId, useRef } from 'react';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import {
    Bold, Code2, Eye, Heading2, ImagePlus, Italic, Link2, List,
    ListOrdered, Minus, Pilcrow, Quote, Redo2, RemoveFormatting,
    Strikethrough, Table2, Underline, Undo2,
} from 'lucide-react';

import { TextStyle } from '@tiptap/extension-text-style';

const allowedTags = new Set(['P', 'DIV', 'BR', 'B', 'STRONG', 'I', 'EM', 'U', 'S', 'STRIKE', 'UL', 'OL', 'LI', 'H2', 'H3', 'BLOCKQUOTE', 'SPAN', 'H4', 'A', 'IMG', 'TABLE', 'THEAD', 'TBODY', 'TR', 'TH', 'TD', 'PRE', 'CODE', 'HR']);

// Rebuild allowed product content with safe URLs and explicitly allowed attributes.
export function descriptionHtml(value = '') {
  const source = String(value);
  const output = document.createElement('div');
  if (!/<\/?[a-z][\s\S]*>/i.test(source)) {
    output.textContent = source;
    return output.innerHTML.replace(/\n/g, '<br>');
  }
  const parsed = new DOMParser().parseFromString(source, 'text/html');
  function safeUrl(value) {
    if (!value.trim()) return null;
    try {
      const url = new URL(value, window.location.origin);
      return ['http:', 'https:'].includes(url.protocol) ? url.href : null;
    } catch { return null; }
  }
  function append(node, parent) {
    if (node.nodeType === 3) { parent.append(document.createTextNode(node.textContent)); return; }
    if (node.nodeType !== 1 || ['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'SVG', 'MATH', 'TEMPLATE'].includes(node.tagName)) return;
    const target = allowedTags.has(node.tagName) ? document.createElement(node.tagName.toLowerCase()) : parent;
    if (target !== parent) {
      if (node.tagName === 'SPAN' && ['300', '400', '700'].includes(node.style.fontWeight)) {
        target.style.fontWeight = node.style.fontWeight;
      }
      if (node.tagName === 'A') {
        const href = safeUrl(node.getAttribute('href') || '');
        if (href) target.setAttribute('href', href);
        target.setAttribute('rel', 'noopener noreferrer');
      }
      if (node.tagName === 'IMG') {
        const src = safeUrl(node.getAttribute('src') || '');
        if (!src) return;
        target.setAttribute('src', src);
        target.setAttribute('alt', node.getAttribute('alt') || '');
      }
      if (['TD', 'TH'].includes(node.tagName)) {
        for (const key of ['colspan', 'rowspan']) {
          const count = Number(node.getAttribute(key));
          if (Number.isInteger(count) && count > 0 && count <= 100) target.setAttribute(key, count);
        }
      }
      parent.append(target);
    }
    node.childNodes.forEach(child => append(child, target));
  }
  parsed.body.childNodes.forEach(node => append(node, output));
  return (output.textContent.trim() || output.querySelector('img, hr, table')) ? output.innerHTML : '';
}

export function RichText({ value }) {
  return <div className="product-rich-text" dangerouslySetInnerHTML={{ __html: descriptionHtml(value) }} />;
}

const FontWeight = TextStyle.extend({
  addAttributes() {
    return {
      ...this.parent?.(),
      fontWeight: {
        default: null,
        parseHTML: element => ['300', '400', '700'].includes(element.style.fontWeight) ? element.style.fontWeight : null,
        renderHTML: attributes => attributes.fontWeight ? { style: `font-weight: ${attributes.fontWeight}` } : {},
      },
    };
  },
});

const modes = [
    ['visual', 'Visual', Pilcrow],
    ['html', 'HTML', Code2],
    ['preview', 'Preview', Eye],
];

function ToolbarButton({ active = false, disabled = false, label, onClick, children }) {
    return <button type="button" className={`btn btn-sm gap-2 ${active ? 'btn-neutral' : 'btn-ghost'}`} disabled={disabled} aria-label={label} title={label} aria-pressed={active} onMouseDown={event => event.preventDefault()} onClick={onClick}>
        {children}<span className="hidden xl:inline">{label}</span>
    </button>;
}

function EditorToolbar({ editor }) {
    const state = useEditorState({
        editor,
        selector: ({ editor: current }) => current ? ({
            bold: current.isActive('bold'), light: current.isActive('textStyle', { fontWeight: '300' }), italic: current.isActive('italic'), underline: current.isActive('underline'),
            strike: current.isActive('strike'), heading2: current.isActive('heading', { level: 2 }),
            heading3: current.isActive('heading', { level: 3 }), bulletList: current.isActive('bulletList'),
            orderedList: current.isActive('orderedList'), blockquote: current.isActive('blockquote'),
            codeBlock: current.isActive('codeBlock'), canUndo: current.can().undo(),
            canRedo: current.can().redo(), inTable: current.isActive('table'),
        }) : null,
    });

    if (!editor || !state) return null;

    const setLink = () => {
        const previous = editor.getAttributes('link').href || '';
        const href = window.prompt('Link URL', previous || 'https://');
        if (href === null) return;
        if (!href.trim()) editor.chain().focus().extendMarkRange('link').unsetLink().run();
        else editor.chain().focus().extendMarkRange('link').setLink({ href: href.trim() }).run();
    };

    const addImage = () => {
        const src = window.prompt('Image URL', 'https://');
        if (!src?.trim()) return;
        const alt = window.prompt('Describe the image for accessibility and SEO', '') || '';
        editor.chain().focus().setImage({ src: src.trim(), alt: alt.trim(), title: alt.trim() }).run();
    };

    return <div className="flex flex-wrap items-center gap-1 border-b border-base-300 bg-base-200/60 p-2">
        <ToolbarButton label="Undo" disabled={!state.canUndo} onClick={() => editor.chain().focus().undo().run()}><Undo2 size={16} /></ToolbarButton>
        <ToolbarButton label="Redo" disabled={!state.canRedo} onClick={() => editor.chain().focus().redo().run()}><Redo2 size={16} /></ToolbarButton>
        <span className="mx-1 h-6 w-px bg-base-300" />
        <ToolbarButton label="Paragraph" active={editor.isActive('paragraph')} onClick={() => editor.chain().focus().setParagraph().run()}><Pilcrow size={16} /></ToolbarButton>
        <ToolbarButton label="Heading 2" active={state.heading2} onClick={() => editor.chain().focus().toggleHeading({ level: 2 }).run()}><Heading2 size={16} /></ToolbarButton>
        <ToolbarButton label="Heading 3" active={state.heading3} onClick={() => editor.chain().focus().toggleHeading({ level: 3 }).run()}><span className="text-xs font-black">H3</span></ToolbarButton>
        <span className="mx-1 h-6 w-px bg-base-300" />
        <ToolbarButton label="Bold" active={state.bold} onClick={() => editor.chain().focus().unsetMark('textStyle').toggleBold().run()}><Bold size={16} /></ToolbarButton>
        <ToolbarButton label="Light" active={editor.isActive('textStyle', { fontWeight: '300' })} onClick={() => editor.chain().focus().unsetBold().setMark('textStyle', { fontWeight: '300' }).run()}><span className="font-light">L</span></ToolbarButton>
        <ToolbarButton label="Italic" active={state.italic} onClick={() => editor.chain().focus().toggleItalic().run()}><Italic size={16} /></ToolbarButton>
        <ToolbarButton label="Underline" active={state.underline} onClick={() => editor.chain().focus().toggleUnderline().run()}><Underline size={16} /></ToolbarButton>
        <ToolbarButton label="Strike" active={state.strike} onClick={() => editor.chain().focus().toggleStrike().run()}><Strikethrough size={16} /></ToolbarButton>
        <ToolbarButton label="Bullets" active={state.bulletList} onClick={() => editor.chain().focus().toggleBulletList().run()}><List size={16} /></ToolbarButton>
        <ToolbarButton label="Numbered list" active={state.orderedList} onClick={() => editor.chain().focus().toggleOrderedList().run()}><ListOrdered size={16} /></ToolbarButton>
        <ToolbarButton label="Quote" active={state.blockquote} onClick={() => editor.chain().focus().toggleBlockquote().run()}><Quote size={16} /></ToolbarButton>
        <ToolbarButton label="Code block" active={state.codeBlock} onClick={() => editor.chain().focus().toggleCodeBlock().run()}><Code2 size={16} /></ToolbarButton>
        <ToolbarButton label="Link" active={editor.isActive('link')} onClick={setLink}><Link2 size={16} /></ToolbarButton>
        <ToolbarButton label="Image" onClick={addImage}><ImagePlus size={16} /></ToolbarButton>
        <ToolbarButton label="Table" active={state.inTable} onClick={() => editor.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run()}><Table2 size={16} /></ToolbarButton>
        {state.inTable && <>
            <ToolbarButton label="Add row" onClick={() => editor.chain().focus().addRowAfter().run()}><span className="text-xs font-black">+ Row</span></ToolbarButton>
            <ToolbarButton label="Add column" onClick={() => editor.chain().focus().addColumnAfter().run()}><span className="text-xs font-black">+ Col</span></ToolbarButton>
            <ToolbarButton label="Delete table" onClick={() => editor.chain().focus().deleteTable().run()}><span className="text-xs font-black">Delete</span></ToolbarButton>
        </>}
        <ToolbarButton label="Divider" onClick={() => editor.chain().focus().setHorizontalRule().run()}><Minus size={16} /></ToolbarButton>
        <ToolbarButton label="Clear formatting" onClick={() => editor.chain().focus().unsetAllMarks().clearNodes().run()}><RemoveFormatting size={16} /></ToolbarButton>
    </div>;
}

export default function RichTextEditor({ label, value = '', onChange, compact = false }) {
    const id = useId();
    const [mode, setMode] = useState('visual');
    const [html, setHtml] = useState(value);
    const lastValue = useRef(value);
    const editor = useEditor({
        immediatelyRender: false,
        extensions: [
            StarterKit.configure({ heading: { levels: [2, 3, 4] }, link: { openOnClick: false, autolink: true, defaultProtocol: 'https' } }),
            Image.configure({ allowBase64: false }),
            TableKit.configure({ table: { resizable: true } }),
            FontWeight,
        ],
        content: descriptionHtml(value),
        editorProps: {
            attributes: { role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': id,
                class: `product-rich-text p-5 focus:outline-none ${compact ? 'min-h-40' : 'min-h-80'}` },
            transformPastedHTML: content => descriptionHtml(content),
        },
        onUpdate: ({ editor: current }) => {
            const next = current.isEmpty ? '' : descriptionHtml(current.getHTML());
            setHtml(next);
            lastValue.current = next;
            onChange(next);
        },
    });

    useEffect(() => {
        if (value !== lastValue.current) {
            setHtml(value);
            editor?.commands.setContent(descriptionHtml(value), { emitUpdate: false });
            lastValue.current = value;
        }
    }, [editor, value]);

    const selectMode = nextMode => {
        if (mode === 'html' && nextMode !== 'html') {
            const safe = descriptionHtml(html);
            editor?.commands.setContent(safe, { emitUpdate: false });
            setHtml(safe);
            lastValue.current = safe;
            onChange(safe);
        }
        setMode(nextMode);
    };

    return <div className="form-control flex flex-col gap-1">
        <span id={id} className="text-sm font-medium">{label}</span>
        <div className="overflow-hidden rounded-box border border-base-300 bg-base-100 shadow-sm">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-base-300 px-3 py-2">
                <div role="tablist" aria-label={`${label} editor mode`} className="tabs tabs-box">
                    {modes.map(([key, title, Icon]) => <button key={key} type="button" role="tab" aria-selected={mode === key}
                        className={`tab gap-2 ${mode === key ? 'tab-active' : ''}`} onClick={() => selectMode(key)}><Icon size={15} />{title}</button>)}
                </div>
                <p className="text-xs text-base-content/55">Edit visually or paste HTML, then check Preview.</p>
            </div>
            {mode === 'visual' && <><EditorToolbar editor={editor} /><EditorContent editor={editor} /></>}
            {mode === 'html' && <textarea value={html} onChange={event => {
                const next = event.target.value;
                setHtml(next);
                const safe = descriptionHtml(next);
                lastValue.current = safe;
                onChange(safe);
            }} spellCheck={false} aria-label={`${label} HTML`}
                className="min-h-80 w-full resize-y border-0 bg-neutral p-5 font-mono text-sm leading-6 text-neutral-content outline-none" />}
            {mode === 'preview' && <div role="region" aria-label={`${label} preview`} className="min-h-40 p-5"><RichText value={html} /></div>}
        </div>
    </div>;
}
