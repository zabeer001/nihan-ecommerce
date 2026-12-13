import { useEffect, useState } from 'react';
import { input, request } from '../catalog/catalogUi';

const errorMessage = error => Object.values(error.validationErrors || {}).flat().join(' ') || error.message;

function LinkRow({ link, onSaved, onRemoved }) {
    const [draft, setDraft] = useState({ label: link.label, url: link.url, show: link.show });
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const formId = `storefront-link-${link.key}`;

    function change(field, value) {
        setDraft(current => ({ ...current, [field]: value }));
        setNotice('');
    }

    async function save(event) {
        event.preventDefault();
        setBusy(true); setError(''); setNotice('');
        try {
            const saved = await request(link.id ? `links/${link.id}` : 'links', {
                method: link.id ? 'PUT' : 'POST', body: draft,
            });
            onSaved(saved);
            setNotice('Saved.');
        } catch (error) { setError(errorMessage(error)); }
        finally { setBusy(false); }
    }

    async function remove() {
        setBusy(true); setError('');
        try {
            if (link.id) await request(`links/${link.id}`, { method: 'DELETE' });
            onRemoved();
        } catch (error) { setError(errorMessage(error)); setBusy(false); }
    }

    return <>
        <tr>
            <td><input form={formId} aria-label="Link text" className={input} required maxLength={100}
                placeholder="Instagram" value={draft.label} disabled={busy} onChange={event => change('label', event.target.value)} /></td>
            <td><input form={formId} aria-label="Link URL" className={input} type="url" required maxLength={2048}
                placeholder="https://…" value={draft.url} disabled={busy} onChange={event => change('url', event.target.value)} /></td>
            <td><input form={formId} aria-label={`Show ${draft.label || 'link'} on website`} type="checkbox" className="checkbox checkbox-primary"
                checked={draft.show} disabled={busy} onChange={event => change('show', event.target.checked)} /></td>
            <td><form id={formId} onSubmit={save} className="flex gap-2">
                <button className="btn btn-primary btn-sm" disabled={busy}>{busy ? 'Saving…' : 'Save'}</button>
                <button type="button" className="btn btn-ghost btn-sm" disabled={busy} onClick={remove}>{link.id ? 'Delete' : 'Cancel'}</button>
            </form></td>
        </tr>
        {(error || notice) && <tr><td colSpan={4}>
            {error ? <p role="alert" className="text-error">{error}</p> : <p role="status" className="text-success">{notice}</p>}
        </td></tr>}
    </>;
}

export default function LinksSettings() {
    const [links, setLinks] = useState(null);
    const [error, setError] = useState('');
    const [retry, setRetry] = useState(0);

    useEffect(() => {
        let active = true;
        request('links').then(data => {
            if (active) { setLinks(data.map(link => ({ ...link, key: String(link.id) }))); setError(''); }
        }).catch(error => { if (active) setError(errorMessage(error)); });
        return () => { active = false; };
    }, [retry]);

    return <section className="rounded-box border border-base-300 bg-base-100 p-6 space-y-4">
        <h2 className="text-xl font-bold">Links</h2>
        <p className="text-sm">Manage the links in the website’s Follow section. Edit the text and URL, tick Show to display a link, then save the row.</p>
        {error && <div role="alert" className="alert alert-error">{error}<button type="button" className="btn btn-sm" onClick={() => setRetry(value => value + 1)}>Retry</button></div>}
        {!links ? <p role="status">{error ? 'Links could not be loaded.' : 'Loading links…'}</p> : <>
            <div className="overflow-x-auto"><table className="table w-full">
                <thead><tr><th>Text</th><th>URL</th><th>Show</th><th>Actions</th></tr></thead>
                <tbody>{links.map(link => <LinkRow key={link.key} link={link}
                    onSaved={saved => setLinks(current => current.map(row => row.key === link.key ? { ...saved, key: row.key } : row))}
                    onRemoved={() => setLinks(current => current.filter(row => row.key !== link.key))} />)}
                    {!links.length && <tr><td colSpan={4}>No links yet. Add Instagram, Facebook, YouTube, or any other website.</td></tr>}
                </tbody>
            </table></div>
            <button type="button" className="btn btn-outline btn-sm" onClick={() => setLinks(current => [...current, {
                key: crypto.randomUUID(), label: '', url: '', show: true,
            }])}>Add link</button>
        </>}
    </section>;
}
