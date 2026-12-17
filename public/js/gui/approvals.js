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
