<?php

namespace UptdPelita\QueueMonitor\Support;

/**
 * Maps semantic UI element names to the CSS classes of the active theme.
 *
 * Usage in views: class="{{ $ui('btn btn-primary btn-sm') }}"
 */
class Theme
{
    public const THEMES = ['bootstrap', 'tailwind', 'custom'];

    /**
     * @var array<string, string>
     */
    protected array $classes;

    public function __construct(protected string $name)
    {
        if (! in_array($name, self::THEMES, true)) {
            $this->name = 'custom';
        }

        $this->classes = array_merge(
            $this->defaults()[$this->name],
            (array) config("queue-monitor.classes.{$this->name}", []),
        );
    }

    public function name(): string
    {
        return $this->name;
    }

    public function __invoke(string ...$keys): string
    {
        $classes = [];

        foreach ($keys as $group) {
            foreach (preg_split('/\s+/', trim($group)) ?: [] as $key) {
                if ($key !== '') {
                    $classes[] = $this->classes[$key] ?? '';
                }
            }
        }

        return trim(implode(' ', array_filter($classes)));
    }

    /**
     * Badge variant for a job / worker status.
     */
    public function statusBadge(string $status): string
    {
        return $this('badge badge-'.match ($status) {
            'completed', 'online', 'idle', 'finished', 'running' => 'success',
            'failed', 'offline', 'cancelled' => 'danger',
            'released', 'paused', 'stopping', 'delayed' => 'warning',
            'busy', 'processing', 'reserved', 'pending' => 'info',
            default => 'neutral',
        });
    }

    /**
     * @return array<string, array<string, string>>
     */
    protected function defaults(): array
    {
        return [
            'bootstrap' => [
                'body' => 'bg-body-tertiary',
                'shell' => 'container-xxl py-4',
                'topbar' => 'd-flex flex-wrap align-items-center justify-content-between gap-3 mb-3',
                'brand' => 'h4 mb-0 fw-semibold text-body text-decoration-none',
                'nav' => 'nav nav-pills flex-wrap gap-1 mb-4',
                'nav-link' => 'nav-link',
                'nav-link-active' => 'nav-link active',
                'header' => 'd-flex flex-wrap align-items-start justify-content-between gap-3 mb-4',
                'title' => 'h3 mb-1',
                'subtitle' => 'text-body-secondary mb-0',
                'section' => 'mb-4',
                'card' => 'card shadow-sm',
                'card-header' => 'card-header bg-body d-flex flex-wrap align-items-center justify-content-between gap-2',
                'card-title' => 'h6 mb-0',
                'card-body' => 'card-body',
                'grid' => 'row row-cols-2 row-cols-md-4 row-cols-xl-6 g-3',
                'grid-item' => 'col',
                'stat' => 'card shadow-sm h-100 card-body',
                'stat-label' => 'small text-body-secondary text-uppercase fw-semibold',
                'stat-value' => 'fs-3 fw-semibold',
                'stat-hint' => 'small text-body-secondary',
                'table-wrap' => 'table-responsive',
                'table' => 'table table-hover align-middle mb-0 small',
                'badge' => 'badge',
                'badge-success' => 'text-bg-success',
                'badge-danger' => 'text-bg-danger',
                'badge-warning' => 'text-bg-warning',
                'badge-info' => 'text-bg-info',
                'badge-neutral' => 'text-bg-secondary',
                'btn' => 'btn',
                'btn-primary' => 'btn-primary',
                'btn-secondary' => 'btn-outline-secondary',
                'btn-danger' => 'btn-outline-danger',
                'btn-danger-solid' => 'btn-danger',
                'btn-warning' => 'btn-outline-warning',
                'btn-success' => 'btn-outline-success',
                'btn-sm' => 'btn-sm',
                'input' => 'form-control form-control-sm',
                'select' => 'form-select form-select-sm',
                'label' => 'form-label small fw-semibold',
                'checkbox' => 'form-check-input',
                'alert' => 'alert py-2',
                'alert-success' => 'alert-success',
                'alert-danger' => 'alert-danger',
                'alert-warning' => 'alert-warning',
                'alert-info' => 'alert-info',
                'muted' => 'text-body-secondary',
                'small' => 'small',
                'mono' => 'font-monospace',
                'pre' => 'bg-body-tertiary border rounded p-3 small mb-0',
                'link' => 'link-primary',
                'toolbar' => 'd-flex flex-wrap align-items-center gap-2',
                'tabs' => 'nav nav-tabs mb-3',
                'tab' => 'nav-link',
                'tab-active' => 'nav-link active',
                'empty' => 'text-center text-body-secondary py-5',
                'progress' => 'progress',
                'progress-bar' => 'progress-bar',
                'dialog' => 'border-0 rounded-3 shadow p-0 bg-body text-body',
                'dl' => 'row mb-0 small',
                'dt' => 'col-sm-4 text-body-secondary',
                'dd' => 'col-sm-8 mb-2 text-break',
                'text-danger' => 'text-danger',
                'text-success' => 'text-success',
                'pagination' => 'd-flex flex-wrap align-items-center justify-content-between gap-2 mt-3',
            ],
            'tailwind' => [
                'body' => 'bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100 antialiased',
                'shell' => 'mx-auto max-w-7xl px-4 py-6',
                'topbar' => 'mb-4 flex flex-wrap items-center justify-between gap-3',
                'brand' => 'text-lg font-semibold text-slate-900 dark:text-white',
                'nav' => 'mb-6 flex flex-wrap gap-1 rounded-xl border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900',
                'nav-link' => 'rounded-lg px-3 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800',
                'nav-link-active' => 'rounded-lg px-3 py-1.5 text-sm font-medium bg-indigo-600 text-white',
                'header' => 'mb-6 flex flex-wrap items-start justify-between gap-3',
                'title' => 'text-2xl font-semibold tracking-tight',
                'subtitle' => 'mt-1 text-sm text-slate-500 dark:text-slate-400',
                'section' => 'mb-6',
                'card' => 'overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900',
                'card-header' => 'flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800',
                'card-title' => 'text-sm font-semibold',
                'card-body' => 'p-4',
                'grid' => 'grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-6',
                'grid-item' => '',
                'stat' => 'h-full rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900',
                'stat-label' => 'text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400',
                'stat-value' => 'mt-1 text-2xl font-semibold tabular-nums',
                'stat-hint' => 'mt-1 text-xs text-slate-500 dark:text-slate-400',
                'table-wrap' => 'overflow-x-auto',
                'table' => 'min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800 [&_th]:px-4 [&_th]:py-2 [&_th]:text-left [&_th]:text-xs [&_th]:font-semibold [&_th]:uppercase [&_th]:text-slate-500 [&_td]:px-4 [&_td]:py-2 [&_td]:align-middle [&_tbody_tr]:border-t [&_tbody_tr]:border-slate-100 dark:[&_tbody_tr]:border-slate-800 [&_tbody_tr:hover]:bg-slate-50 dark:[&_tbody_tr:hover]:bg-slate-800/50',
                'badge' => 'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
                'badge-success' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
                'badge-danger' => 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300',
                'badge-warning' => 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
                'badge-info' => 'bg-sky-100 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300',
                'badge-neutral' => 'bg-slate-100 text-slate-700 dark:bg-slate-700/50 dark:text-slate-300',
                'btn' => 'inline-flex items-center justify-center gap-1 rounded-lg border px-3 py-1.5 text-sm font-medium transition disabled:opacity-50 cursor-pointer',
                'btn-primary' => 'border-indigo-600 bg-indigo-600 text-white hover:bg-indigo-500',
                'btn-secondary' => 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800',
                'btn-danger' => 'border-rose-300 bg-white text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:bg-transparent dark:text-rose-300',
                'btn-danger-solid' => 'border-rose-600 bg-rose-600 text-white hover:bg-rose-500',
                'btn-warning' => 'border-amber-300 bg-white text-amber-700 hover:bg-amber-50 dark:border-amber-500/40 dark:bg-transparent dark:text-amber-300',
                'btn-success' => 'border-emerald-300 bg-white text-emerald-700 hover:bg-emerald-50 dark:border-emerald-500/40 dark:bg-transparent dark:text-emerald-300',
                'btn-sm' => 'px-2 py-1 text-xs',
                'input' => 'block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm shadow-sm focus:border-indigo-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900',
                'select' => 'block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm shadow-sm focus:border-indigo-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900',
                'label' => 'mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300',
                'checkbox' => 'size-4 rounded border-slate-300 text-indigo-600',
                'alert' => 'mb-4 rounded-lg border px-4 py-2 text-sm',
                'alert-success' => 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200',
                'alert-danger' => 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200',
                'alert-warning' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200',
                'alert-info' => 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-200',
                'muted' => 'text-slate-500 dark:text-slate-400',
                'small' => 'text-xs',
                'mono' => 'font-mono',
                'pre' => 'overflow-auto rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs dark:border-slate-800 dark:bg-slate-950',
                'link' => 'font-medium text-indigo-600 hover:underline dark:text-indigo-400',
                'toolbar' => 'flex flex-wrap items-center gap-2',
                'tabs' => 'mb-4 flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-800',
                'tab' => '-mb-px border-b-2 border-transparent px-3 py-2 text-sm font-medium text-slate-500 hover:text-slate-800 dark:text-slate-400',
                'tab-active' => '-mb-px border-b-2 border-indigo-600 px-3 py-2 text-sm font-semibold text-indigo-600 dark:text-indigo-400',
                'empty' => 'py-12 text-center text-sm text-slate-500 dark:text-slate-400',
                'progress' => 'h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800',
                'progress-bar' => 'h-full bg-indigo-600',
                'dialog' => 'm-auto w-full max-w-md rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-900/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100',
                'dl' => 'grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-3',
                'dt' => 'text-slate-500 dark:text-slate-400',
                'dd' => 'break-words sm:col-span-2',
                'text-danger' => 'text-rose-600 dark:text-rose-400',
                'text-success' => 'text-emerald-600 dark:text-emerald-400',
                'pagination' => 'mt-4 flex flex-wrap items-center justify-between gap-2',
            ],
            'custom' => [
                'body' => 'qm-body',
                'shell' => 'qm-shell',
                'topbar' => 'qm-topbar',
                'brand' => 'qm-brand',
                'nav' => 'qm-nav',
                'nav-link' => 'qm-nav__link',
                'nav-link-active' => 'qm-nav__link is-active',
                'header' => 'qm-header',
                'title' => 'qm-title',
                'subtitle' => 'qm-subtitle',
                'section' => 'qm-section',
                'card' => 'qm-card',
                'card-header' => 'qm-card__header',
                'card-title' => 'qm-card__title',
                'card-body' => 'qm-card__body',
                'grid' => 'qm-grid',
                'grid-item' => '',
                'stat' => 'qm-stat',
                'stat-label' => 'qm-stat__label',
                'stat-value' => 'qm-stat__value',
                'stat-hint' => 'qm-stat__hint',
                'table-wrap' => 'qm-table-wrap',
                'table' => 'qm-table',
                'badge' => 'qm-badge',
                'badge-success' => 'qm-badge--success',
                'badge-danger' => 'qm-badge--danger',
                'badge-warning' => 'qm-badge--warning',
                'badge-info' => 'qm-badge--info',
                'badge-neutral' => 'qm-badge--neutral',
                'btn' => 'qm-btn',
                'btn-primary' => 'qm-btn--primary',
                'btn-secondary' => 'qm-btn--secondary',
                'btn-danger' => 'qm-btn--danger',
                'btn-danger-solid' => 'qm-btn--danger-solid',
                'btn-warning' => 'qm-btn--warning',
                'btn-success' => 'qm-btn--success',
                'btn-sm' => 'qm-btn--sm',
                'input' => 'qm-input',
                'select' => 'qm-input qm-select',
                'label' => 'qm-label',
                'checkbox' => 'qm-checkbox',
                'alert' => 'qm-alert',
                'alert-success' => 'qm-alert--success',
                'alert-danger' => 'qm-alert--danger',
                'alert-warning' => 'qm-alert--warning',
                'alert-info' => 'qm-alert--info',
                'muted' => 'qm-muted',
                'small' => 'qm-small',
                'mono' => 'qm-mono',
                'pre' => 'qm-pre',
                'link' => 'qm-link',
                'toolbar' => 'qm-toolbar',
                'tabs' => 'qm-tabs',
                'tab' => 'qm-tabs__tab',
                'tab-active' => 'qm-tabs__tab is-active',
                'empty' => 'qm-empty',
                'progress' => 'qm-progress',
                'progress-bar' => 'qm-progress__bar',
                'dialog' => 'qm-dialog',
                'dl' => 'qm-dl',
                'dt' => 'qm-dl__term',
                'dd' => 'qm-dl__desc',
                'text-danger' => 'qm-text-danger',
                'text-success' => 'qm-text-success',
                'pagination' => 'qm-pagination',
            ],
        ];
    }
}
