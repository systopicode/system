<section class="widget" id="approvals" data-feedback="none">
    <header><h2>Trusted people and devices</h2></header>
    <?php if ($localApproval) { ?>
        <main>
            <fluxo-approvals data-account="<?= $e(parse_url($approval, PHP_URL_FRAGMENT)) ?>" data-login-offer="<?= $e($offer) ?>">
                <?php
                // Keep IDs and label references separate from the rest of the profile.
                echo str_replace([' id="', ' aria-labelledby="', ' form="'],
                    [' id="approval-', ' aria-labelledby="approval-', ' form="approval-'],
                    file_get_contents(dirname(__DIR__, 4).'/approvals/page.html'));
                ?>
            </fluxo-approvals>
        </main>
    <?php } else { ?>
        <main><p>Review sensitive actions and manage approved browsers.</p></main>
        <footer><a class="button submit" rel="noopener noreferrer" target="_blank" href="<?= $e($approval) ?>">Manage approvals</a></footer>
    <?php } ?>
</section>
