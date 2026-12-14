import { useEffect, useRef } from 'react';

export default function OrderStatusModal({ order, busy, error, onClose, onSave }) {
  const dialogRef = useRef(null);
  useEffect(() => {
    const dialog = dialogRef.current;
    dialog.showModal();
    return () => dialog.close();
  }, []);

  return <dialog ref={dialogRef} className="modal" aria-labelledby="order-status-title"
    aria-describedby="order-status-description" onCancel={event => {
      event.preventDefault();
      if (!busy) onClose();
    }}>
    <div className="modal-box space-y-4">
      <h2 id="order-status-title" className="text-xl font-bold">Save order status?</h2>
      <p id="order-status-description">Change order <strong>#{order.id}</strong> from <strong>{order.previousStatus}</strong> to <strong>{order.status}</strong>?</p>
      {error && <p role="alert" className="alert alert-error">{error}</p>}
      <div className="modal-action">
        <button type="button" className="btn" autoFocus disabled={busy} onClick={onClose}>Cancel</button>
        <button type="button" className="btn btn-primary" disabled={busy} onClick={onSave}>{busy ? 'Saving…' : 'Save'}</button>
      </div>
    </div>
  </dialog>;
}
