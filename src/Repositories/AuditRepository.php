<?php

namespace UptdPelita\QueueMonitor\Repositories;

use UptdPelita\QueueMonitor\QueueMonitor;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records who performed which dashboard action.
 */
class AuditRepository
{
    public function __construct(protected Request $request) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function log(string $action, ?string $connection = null, ?string $queue = null, ?string $target = null, array $meta = []): void
    {
        $user = $this->request->user();
        $userName = $user ? (string) ($user->name ?? $user->email ?? $user->getAuthIdentifier()) : null;

        Log::info('[queue-monitor] '.$action, array_filter([
            'user' => $userName,
            'connection' => $connection,
            'queue' => $queue,
            'target' => $target,
            ...$meta,
        ], fn ($value) => $value !== null));

        if (! QueueMonitor::installed()) {
            return;
        }

        try {
            QueueMonitor::table(QueueMonitor::TABLE_AUDITS)->insert([
                'user_id' => $user ? (string) $user->getAuthIdentifier() : null,
                'user_name' => $userName ? Str::limit($userName, 250) : null,
                'action' => $action,
                'connection' => $connection,
                'queue' => $queue,
                'target' => $target ? Str::limit($target, 2000) : null,
                'meta' => $meta === [] ? null : json_encode($meta),
                'ip' => $this->request->ip(),
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  array{action?: string|null, search?: string|null}  $filters
     */
    public function paginate(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        if (! QueueMonitor::installed()) {
            return new LengthAwarePaginator([], 0, $perPage, $page);
        }

        $search = trim((string) ($filters['search'] ?? ''));

        return QueueMonitor::table(QueueMonitor::TABLE_AUDITS)
            ->when($filters['action'] ?? null, fn (Builder $query, string $action) => $query->where('action', $action))
            ->when($search !== '', function (Builder $query) use ($search) {
                $pattern = '%'.str_replace(['%', '_'], '', $search).'%';

                $query->where(fn (Builder $query) => $query
                    ->where('user_name', 'like', $pattern)
                    ->orWhere('queue', 'like', $pattern)
                    ->orWhere('target', 'like', $pattern));
            })
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * @return list<string>
     */
    public function actions(): array
    {
        if (! QueueMonitor::installed()) {
            return [];
        }

        return QueueMonitor::table(QueueMonitor::TABLE_AUDITS)->distinct()->orderBy('action')->pluck('action')->all();
    }

    public function prune(int $hours): int
    {
        return QueueMonitor::table(QueueMonitor::TABLE_AUDITS)->where('created_at', '<', now()->subHours($hours))->delete();
    }
}
