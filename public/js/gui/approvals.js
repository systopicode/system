// The profile can be replaced by CMS navigation without a page load.
customElements.define('fluxo-approvals', class extends HTMLElement {
    async connectedCallback() {
        const path = location.pathname;
        const admin = path.lastIndexOf('/admin/');
        if (window !== top || admin < 0) return;
        try {
            const module = await import(location.origin + path.slice(0, admin) + '/fluxo-approvals/devices.js');
            if (this.isConnected && !this.dispose) this.dispose = module.mount(this);
        } catch {
            this.textContent = 'Could not load approvals. Reload Sign-in & Security or contact the person who set up this CMS.';
        }
    }

    disconnectedCallback() {
        this.dispose?.();
        this.dispose = null;
    }
});

// Invoked only for an approval response from the current CMS installation.
window.fluxoReview = async function (request) {
    const path = location.pathname;
    const admin = path.lastIndexOf('/admin/');
    if (admin < 0 || !/^[1-9]\d*\.[a-f0-9]{64}\.[a-f0-9]{64}\.(retry|queued)$/.test(request)) return false;
    const [actor, ref, tag, mode] = request.split('.');
    const security = {href:path.slice(0,admin)+'/admin/user/security/#approvals',label:'Open Sign-in & Security'};
    window.cmsFeedback?.notice('');
    document.querySelector('[data-client-action-messages]')?.replaceChildren();
    try {
        const module = await import(location.origin + path.slice(0, admin) + '/fluxo-approvals/devices.js');
        let cancelled;
        if (await module.review(Number(actor), ref, tag, action => { cancelled = action; })) {
            if (mode === 'queued') window.cmsFeedback?.notice('Approved. Check delivery in Signage.');
            return true;
        }
        if (cancelled) {
            window.cmsFeedback?.notice(cancelled === 'publish' ? 'Publication cancelled. Playback unchanged.' : 'Delivery cancelled. Nothing sent.');
        } else if (mode === 'queued') window.cmsFeedback?.actionError?.('No approval given. The request expires automatically.', security);
    } catch (error) {
        const message = error.name === 'TimeoutError' ? 'Approval expired. Request the action again.'
            : error.name === 'NotAllowedError' ? 'Passkey cancelled. Nothing approved.'
            : 'Could not confirm approval. Check this browser and pending requests before trying again.';
        window.cmsFeedback?.actionError?.(message, security);
    } finally {
        if (mode === 'queued') document.querySelectorAll('cms-live-status').forEach(el => el.refresh?.(true));
    }
    return false;
};
