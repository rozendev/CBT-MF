<?php
$pager->setSurroundCount(2);
?>
<?php if (!defined('CBT_PAGINATION_STYLES')): define('CBT_PAGINATION_STYLES', true); ?>
<style>
    .cbt-pagination {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 4px;
    }
    .cbt-pagination .page-link {
        font-variant-numeric: tabular-nums;
        min-width: 32px;
        min-height: 32px;
        padding: 0.25rem 0.6rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px !important;
        margin: 0;
        font-weight: 500;
        line-height: 1.25;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }
    .cbt-pagination .page-item.active .page-link {
        font-weight: 700;
    }
    .cbt-pagination .page-link:focus-visible {
        outline: 2px solid var(--brand-color, var(--color-primary, #0e8a6b));
        outline-offset: 2px;
        box-shadow: 0 0 0 4px var(--brand-ring, rgba(14, 138, 107, 0.25));
        z-index: 3;
    }
</style>
<?php endif; ?>

<nav aria-label="Page navigation">
    <ul class="pagination pagination-sm cbt-pagination mb-0">
        <?php if ($pager->hasPrevious()) : ?>
            <li class="page-item">
                <a class="page-link" href="<?= $pager->getFirst() ?>" aria-label="First">
                    <span aria-hidden="true">&laquo;&laquo;</span>
                </a>
            </li>
            <li class="page-item">
                <a class="page-link" href="<?= $pager->getPrevious() ?>" aria-label="Previous">
                    <span aria-hidden="true">&laquo;</span>
                </a>
            </li>
        <?php endif ?>

        <?php foreach ($pager->links() as $link) : ?>
            <li class="page-item <?= $link['active'] ? 'active' : '' ?>">
                <a class="page-link" href="<?= $link['uri'] ?>"<?= $link['active'] ? ' aria-current="page"' : '' ?>>
                    <?= $link['title'] ?>
                </a>
            </li>
        <?php endforeach ?>

        <?php if ($pager->hasNext()) : ?>
            <li class="page-item">
                <a class="page-link" href="<?= $pager->getNext() ?>" aria-label="Next">
                    <span aria-hidden="true">&raquo;</span>
                </a>
            </li>
            <li class="page-item">
                <a class="page-link" href="<?= $pager->getLast() ?>" aria-label="Last">
                    <span aria-hidden="true">&raquo;&raquo;</span>
                </a>
            </li>
        <?php endif ?>
    </ul>
</nav>
