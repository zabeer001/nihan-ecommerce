import { useEffect, useState } from 'react';
import { usePermissions } from '../../layouts/PermissionsContext';
import { request, input } from '../catalog/catalogUi';

export default function DeliveryChargesSettings() {
    const { can, loading } = usePermissions();
    const allowed = can('delivery.manage');
    const [options, setOptions] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const read = rows => rows.map(row => ({ ...row, charge: (row.charge_cents / 100).toFixed(2) }));
    useEffect(() => {
        if (!allowed) return;
        let active = true;
        request('settings/delivery').then(rows => { if (active) setOptions(read(rows)); })
            .catch(error => { if (active) setError(error.message); });
        return () => { active = false; };
    }, [allowed]);
    function update(id, field, value) {
        setOptions(rows => rows.map(row => row.id === id ? { ...row, [field]: value } : row));
        setNotice('');
    }
    async function save(event) {
        event.preventDefault(); setBusy(true); setError(''); setNotice('');
        try {
            const payload = options.map(({ id, name, active, charge }) => ({ id, name, active, charge_cents: Math.round(Number(charge) * 100) }));
            setOptions(read(await request('settings/delivery', { method: 'PUT', body: { options: payload } })));
            setNotice('Delivery options saved. Checkout will use these charges.');
        } catch (error) { setError(Object.values(error.validationErrors || {}).flat().join(' ') || error.message); }
        finally { setBusy(false); }
    }
    if (loading) return <p role="status">Loading permissions…</p>;
    if (!allowed) return null;
    return <form id="delivery-charges" onSubmit={save} className="rounded-box border border-base-300 bg-base-100 p-6 space-y-4">
        <h2 className="text-xl font-bold">Delivery charges</h2>
        <p className="text-sm text-base-content/60">Add delivery areas and their charges in BDT. Customers choose an active option at checkout. The first active option is selected by default.</p>
        {error && <p role="alert" className="alert alert-error">{error}</p>}
        {notice && <p role="status" className="alert alert-success">{notice}</p>}
        {options === null ? <p role="status">Loading delivery options…</p> : <fieldset disabled={busy} className="space-y-4">
            {options.map(option => <div key={option.id} className="grid items-end gap-3 rounded-box border border-base-300 p-4 sm:grid-cols-[1fr_9rem_auto_auto]">
                <label className="grid gap-1 text-sm">Delivery area<input className={input} required maxLength={100} placeholder="e.g. Inside Dhaka" value={option.name} onChange={event => update(option.id, 'name', event.target.value)} /></label>
                <label className="grid gap-1 text-sm">Charge (BDT)<input className={input} type="number" required min="0" max="1000000" step="0.01" value={option.charge} onChange={event => update(option.id, 'charge', event.target.value)} /></label>
                <label className="flex items-center gap-2 min-h-10 text-sm"><input type="checkbox" className="checkbox checkbox-sm" checked={option.active} onChange={event => update(option.id, 'active', event.target.checked)} />Active</label>
                <button type="button" className="btn" aria-label={`Remove ${option.name || 'delivery option'}`} onClick={() => { setOptions(rows => rows.filter(row => row.id !== option.id)); setNotice(''); }}>Remove</button>
            </div>)}
            {!options.some(option => option.active) && <p className="text-sm text-warning">Checkout is unavailable when no delivery options are active.</p>}
            <div className="flex flex-wrap gap-3">
                <button type="button" className="btn" disabled={options.length >= 50} onClick={() => { setOptions(rows => [...rows, { id: crypto.randomUUID(), name: '', charge: '', active: true }]); setNotice(''); }}>Add delivery option</button>
                <button className="btn btn-primary">{busy ? 'Saving…' : 'Save delivery charges'}</button>
            </div>
        </fieldset>}
    </form>;
}
