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
    window.cmsFeedback?.notice('');
    try {
        const module = await import(location.origin + path.slice(0, admin) + '/fluxo-approvals/devices.js');
        if (await module.review(Number(actor), ref, tag)) {
            if (mode === 'queued') window.cmsFeedback?.notice('Approved. Check delivery in Signage.');
            return true;
        }
        if (mode === 'queued') window.cmsFeedback?.notice('Not approved. The request will expire automatically.');
    } catch (error) {
        window.cmsFeedback?.notice(error.name === 'TimeoutError' ? 'Approval expired. Request the action again.'
            : error.name === 'NotAllowedError' ? 'Passkey cancelled. Nothing approved.'
            : 'Could not approve. Check this browser under Profile → Sign-in & Security.');
    }
    return false;
};
