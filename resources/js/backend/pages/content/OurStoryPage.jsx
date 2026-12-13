import { useEffect, useState } from 'react';
import { Eye, FileText, Save } from 'lucide-react';
import { usePermissions } from '../../layouts/PermissionsContext';
import { Field, input, request } from '../catalog/catalogUi';
import RichTextEditor, { RichText } from '../../shared/RichText';

const message = error => Object.values(error.validationErrors || {}).flat().join(' ') || error.message;

export default function OurStoryPage() {
    const { can, loading } = usePermissions();
    const allowed = can('storefront.manage');
    const [form, setForm] = useState(null);
    const [saved, setSaved] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [preview, setPreview] = useState(false);
    const [reload, setReload] = useState(0);
    const dirty = form && JSON.stringify(form) !== JSON.stringify(saved);

    useEffect(() => {
        if (!allowed) return;
        let active = true;
        request('content/our-story').then(data => {
            if (active) { setForm(data); setSaved(data); setError(''); setNotice(''); }
        }).catch(error => { if (active) setError(message(error)); });
        return () => { active = false; };
    }, [allowed, reload]);

    useEffect(() => {
        if (!dirty) return;
        const warn = event => { event.preventDefault(); event.returnValue = ''; };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    function change(key, value) {
        setForm(current => ({ ...current, [key]: value }));
        setNotice('');
    }

    async function save(event) {
        event.preventDefault();
        setBusy(true); setError(''); setNotice('');
        try {
            const data = await request('content/our-story', { method: 'PUT', body: form });
            setForm(data); setSaved(data);
            setNotice(data.is_published ? 'Our Story saved and published.' : 'Our Story saved. The page is hidden from visitors.');
        } catch (error) { setError(message(error)); }
        finally { setBusy(false); }
    }

    if (loading) return <p role="status">Loading permissions…</p>;
    if (!allowed) return <p role="alert">You do not have permission to edit Our Story.</p>;

    return <div className="mx-auto max-w-6xl space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
            <div><p className="text-sm text-base-content/60">Website content</p><h1 className="mt-1 flex items-center gap-3 text-3xl font-bold"><FileText className="size-7" />Our Story</h1>
                <p className="mt-2 text-sm text-base-content/60">Write your brand’s story and control how it appears on the website.</p></div>
            <button type="button" className="btn btn-outline" disabled={!form} onClick={() => setPreview(value => !value)}><Eye size={17} />{preview ? 'Back to editor' : 'Preview'}</button>
        </div>
        {error && <div role="alert" className="alert alert-error flex flex-wrap justify-between gap-3"><span>{error}</span>
            <button type="button" className="btn btn-sm" disabled={busy} onClick={() => {
                if (!dirty || window.confirm('Reload the latest content? Your unsaved changes will be discarded.')) setReload(value => value + 1);
            }}>Reload content</button></div>}
        {notice && <p role="status" className="alert alert-success">{notice}</p>}
        {!form ? <p role="status">{error ? 'Content could not be loaded.' : 'Loading Our Story…'}</p> : <>
            {preview && <section aria-label="Our Story preview" className="rounded-box bg-[#0e2a20] px-6 py-12 text-[#f4f1e9] md:px-12">
                <p className="mb-6 text-xs uppercase tracking-widest text-[#c2a06b]">Page preview · {form.is_published ? 'Published when saved' : 'Hidden when saved'}</p>
                <h2 className="mb-10 text-4xl font-semibold text-[#c2a06b]">{form.title}</h2>
                <div className={`grid gap-10 ${form.quote ? 'md:grid-cols-2' : ''}`}>
                    {form.quote && <blockquote className="text-2xl leading-snug"><RichText value={form.quote} /></blockquote>}
                    <div className="leading-7"><RichText value={form.body} /></div>
                </div>
            </section>}
            <form onSubmit={save}>
                <fieldset disabled={busy} className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className={`space-y-6 ${preview ? 'hidden' : ''}`}>
                        <section className="rounded-box border border-base-300 bg-base-100 p-6 space-y-5">
                            <h2 className="text-lg font-bold">Page content</h2>
                            <Field label="Page heading"><input className={input} required maxLength={255} value={form.title} onChange={event => change('title', event.target.value)} /></Field>
                            <RichTextEditor label="Opening quote (optional)" compact value={form.quote || ''} onChange={value => change('quote', value)} />
                            <RichTextEditor label="Your story" value={form.body} onChange={value => change('body', value)} />
                        </section>
                    </div>
                    <aside className={`space-y-6 ${preview ? 'lg:col-span-2' : ''}`}>
                        <section className="rounded-box border border-base-300 bg-base-100 p-6 space-y-4">
                            <div className="flex items-center justify-between gap-3"><h2 className="text-lg font-bold">Visibility</h2><span className={`badge ${form.is_published ? 'badge-success' : 'badge-ghost'}`}>{form.is_published ? 'Published' : 'Hidden'}</span></div>
                            <label className="flex cursor-pointer items-center gap-3"><input type="checkbox" className="checkbox checkbox-primary" checked={form.is_published} onChange={event => change('is_published', event.target.checked)} /><span>Published on website</span></label>
                            <p className="text-sm text-base-content/60">Save your changes to update the website. Uncheck Published to hide this page.</p>
                            <button className="btn btn-primary w-full" disabled={busy || !dirty}><Save size={17} />{busy ? 'Saving…' : 'Save changes'}</button>
                            <p role="status" className="text-xs text-base-content/60">{dirty ? 'You have unsaved changes.' : 'All changes saved.'}</p>
                        </section>
                        {!preview && <section className="rounded-box border border-base-300 bg-base-100 p-6 space-y-4">
                            <h2 className="text-lg font-bold">Search appearance</h2>
                            <Field label="SEO title"><input className={input} maxLength={255} value={form.meta_title || ''} onChange={event => change('meta_title', event.target.value)} /></Field>
                            <Field label="SEO description"><textarea className="textarea textarea-bordered w-full min-h-28" maxLength={1000} value={form.meta_description || ''} onChange={event => change('meta_description', event.target.value)} /></Field>
                        </section>}
                    </aside>
                </fieldset>
            </form>
        </>}
    </div>;
}
