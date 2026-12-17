<?php $label = $first ? 'Set up approvals' : 'Manage approvals'; ?>
<section class="widget">
    <header><h2>Trusted people and devices</h2></header>
    <main>
        <p><?= $first ? 'Use the activate.fluxo file from installation once to approve the first browser. If you were invited, ask the installer to finish this step.' : 'Review sensitive actions and manage approved browsers. New browsers need approval from a trusted device.' ?></p>
        <p>Your sign-in passkey can also confirm actions. Each new browser needs approval, even with a synced passkey.</p>
    </main>
    <footer>
        <?php if ($localApproval) { ?>
        <button type="button" class="button" onclick="const panel=this.nextElementSibling; panel.showModal(); panel.querySelector('iframe').src=panel.dataset.url"><?= $label ?></button>
        <dialog aria-label="<?= $label ?>" data-url="<?= $e(str_replace('/#', '/?profile=1#', $approval)) ?>"
                style="width:min(43rem,96vw);max-width:96vw;padding:0;border:0;border-radius:.6rem;margin:auto;background:#eff3f4;box-shadow:0 12px 56px #0005"
                onclose="this.querySelector('iframe').removeAttribute('src')">
            <div style="background:#1e3944;color:white;display:flex;align-items:center;justify-content:space-between;padding:.5rem 1rem">
                <strong>Approvals</strong>
                <button type="button" class="button" onclick="this.closest('dialog').close()">Close</button>
            </div>
            <iframe style="display:block;width:100%;height:min(44rem,calc(90dvh - 4.5rem));border:0"
                    title="Approvals" referrerpolicy="no-referrer" data-login-offer="<?= $e($offer) ?>"></iframe>
        </dialog>
        <?php } else { ?>
        <a class="button" rel="noopener noreferrer" target="_blank" href="<?= $e($approval) ?>"><?= $label ?></a>
        <?php } ?>
    </footer>
</section>
