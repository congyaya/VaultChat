<?php

namespace App\Services\Admin;

use App\Models\Channel;
use App\Models\Export;
use App\Models\Message;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Compliance\ComplianceNotificationService;
use App\Services\Messaging\MessageService;
use App\Support\DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ZipArchive;

// Legal-hold conversation export: builds a password-protected ZIP archive of
// matching messages (batched), checksummed with SHA-256 for integrity.
class ExportService
{
    public function __construct(
        private readonly MessageService $messages,
        private readonly AuditService $audit,
        private readonly ComplianceNotificationService $compliance,
    ) {}

    /**
     * Run an export job. Returns the completed Export record (with checksum)
     * and the generated archive password (returned once, never stored in clear).
     *
     * @param  array<string, mixed>  $filters  user_id, channel_id, keyword, date_from, date_to
     * @return array{export: Export, password: string}
     */
    public function run(User $actor, array $filters): array
    {
        if (! $actor->isAdmin()) {
            throw DomainException::forbidden('Only administrators can export conversations.');
        }

        $export = Export::create([
            'requested_by' => $actor->id,
            'filters' => $filters,
            'status' => 'processing',
        ]);

        try {
            $password = $this->generatePassword();
            [$path, $count, $checksum] = $this->buildArchive($export, $filters, $password, $actor);

            $export->forceFill([
                'status' => 'completed',
                'file_path' => $path,
                'checksum_sha256' => $checksum,
                'message_count' => $count,
                'archive_password_hint' => 'len:'.strlen($password),
                'completed_at' => now(),
            ])->save();

            $this->audit->record('export_created', $actor->id, Export::class, $export->id, [
                'message_count' => $count,
                'checksum_sha256' => $checksum,
            ]);

            // Legal-hold notice: when the export targets a specific channel,
            // post an inline notification so participants are informed their
            // conversation was placed under legal hold / exported.
            if (! empty($filters['channel_id'])) {
                $channel = Channel::find((int) $filters['channel_id']);
                if ($channel !== null) {
                    $this->compliance->announce(
                        $channel,
                        'legal_hold',
                        'Legal-hold export created',
                        "A legal-hold export of this conversation was created ({$count} message(s)).",
                        $actor->id,
                        ['export_id' => $export->id],
                    );
                }
            }

            return ['export' => $export->refresh(), 'password' => $password];
        } catch (\Throwable $e) {
            $export->forceFill(['status' => 'failed', 'error' => $e->getMessage()])->save();
            throw $e;
        }
    }

    /**
     * @return array{0: string, 1: int, 2: string}  [relativePath, count, sha256]
     */
    private function buildArchive(Export $export, array $filters, string $password, User $actor): array
    {
        $limit = (int) config('vaultchat.limits.export_messages');
        $messages = $this->query($filters, $actor)->limit($limit)->get();

        $lines = [];
        foreach ($messages as $message) {
            $lines[] = [
                'id' => $message->id,
                'sequence' => $message->sequence,
                'channel_id' => $message->channel_id,
                'channel' => $message->channel?->name,
                'sender_id' => $message->sender_id,
                'sender' => $message->sender?->display_name,
                'sent_at' => $message->created_at?->format('m/d/Y H:i:s'),
                'type' => $message->type,
                'deleted' => $message->isDeleted(),
                'body' => $this->messages->decryptBody($message),
            ];
        }

        $json = json_encode([
            'export_id' => $export->id,
            'generated_at' => now()->format('m/d/Y H:i:s'),
            'filters' => $filters,
            'message_count' => count($lines),
            'messages' => $lines,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $dir = storage_path('app/exports');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $fileName = 'legal_hold_export_'.$export->id.'_'.now()->format('Ymd_His').'.zip';
        $absolute = $dir.'/'.$fileName;

        $zip = new ZipArchive();
        if ($zip->open($absolute, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw DomainException::unprocessable('Unable to create export archive.');
        }

        // Password-protect the archive entry with AES-256 when supported.
        $zip->setPassword($password);
        $entry = 'export_'.$export->id.'.json';
        $zip->addFromString($entry, (string) $json);

        if (defined('ZipArchive::EM_AES_256')) {
            $zip->setEncryptionName($entry, ZipArchive::EM_AES_256);
        }

        $zip->close();

        $checksum = hash_file('sha256', $absolute);

        return ['exports/'.$fileName, count($lines), (string) $checksum];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Message>
     */
    private function query(array $filters, User $actor)
    {
        $query = Message::query()->with(['sender:id,display_name', 'channel:id,name']);

        // Tenant isolation: a Department Admin may export only messages from
        // channels in their own department. A Super Admin is unrestricted.
        if (! $actor->isSuperAdmin()) {
            $query->whereHas('channel', fn ($q) => $q->where('department_id', $actor->department_id));
        }

        if (! empty($filters['user_id'])) {
            $query->where('sender_id', (int) $filters['user_id']);
        }
        if (! empty($filters['channel_id'])) {
            $query->where('channel_id', (int) $filters['channel_id']);
        }
        if (! empty($filters['keyword'])) {
            $query->whereRaw("search_vector @@ plainto_tsquery('english', ?)", [$filters['keyword']]);
        }
        if (! empty($filters['date_from'])) {
            $query->where('created_at', '>=', $this->parseDate($filters['date_from'])->startOfDay());
        }
        if (! empty($filters['date_to'])) {
            $query->where('created_at', '<=', $this->parseDate($filters['date_to'])->endOfDay());
        }

        return $query->orderBy('sequence');
    }

    private function parseDate(string $value): Carbon
    {
        $value = trim($value);
        if (preg_match('#^\d{2}/\d{2}/\d{4}$#', $value)) {
            return Carbon::createFromFormat('m/d/Y', $value);
        }

        return Carbon::parse($value);
    }

    private function generatePassword(): string
    {
        return Str::password(24, true, true, true, false);
    }
}
