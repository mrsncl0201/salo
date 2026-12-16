<?php

if (!function_exists('renderConfirmModal')) {
    /**
     * Render a shared confirmation <dialog> modal.
     *
     * @param array{
     *   id: string,
     *   title: string,
     *   description: string,
     *   confirm_label: string,
     *   cancel_label: string,
     *   action?: string,
     *   hidden_fields?: array<string, string|int>,
     *   confirm_href?: string,
     *   confirm_class?: string
     * } $config
     */
    function renderConfirmModal(array $config): void
    {
        $id = $config['id'];
        $titleId = $id . '-title';
        $descId = $id . '-desc';
        $confirmClass = $config['confirm_class'] ?? 'btn btn-destructive';
        $isLinkConfirm = !empty($config['confirm_href']);
        ?>
        <dialog id="<?= h($id) ?>" class="confirm-dialog" aria-labelledby="<?= h($titleId) ?>" aria-describedby="<?= h($descId) ?>">
            <div class="confirm-dialog-inner">
                <h3 id="<?= h($titleId) ?>" class="confirm-dialog-title"><?= h($config['title']) ?></h3>
                <p id="<?= h($descId) ?>" class="confirm-dialog-desc"><?= h($config['description']) ?></p>
                <?php if ($isLinkConfirm): ?>
                    <form method="dialog" class="confirm-dialog-actions">
                        <a class="<?= h($confirmClass) ?>" href="<?= h($config['confirm_href']) ?>"><?= h($config['confirm_label']) ?></a>
                        <button class="btn btn-outline" type="button" data-close-dialog><?= h($config['cancel_label']) ?></button>
                    </form>
                <?php else: ?>
                    <form method="POST" action="<?= h($config['action'] ?? '') ?>" class="confirm-dialog-actions">
                        <?php foreach (($config['hidden_fields'] ?? []) as $name => $value): ?>
                            <input type="hidden" name="<?= h($name) ?>" value="<?= h((string) $value) ?>">
                        <?php endforeach; ?>
                        <button class="<?= h($confirmClass) ?>" type="submit"><?= h($config['confirm_label']) ?></button>
                        <button class="btn btn-outline" type="button" data-close-dialog><?= h($config['cancel_label']) ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </dialog>
        <?php
    }
}
