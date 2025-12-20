<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Mail\Mailable;

class NotificationService
{
    /**
     * Send email notification via Mailgun
     */
    public function sendEmail(string $to, string $subject, string $content, string $logId): array
    {
        try {
            // Check if Mailgun is configured
            if (!config('services.mailgun.domain') || !config('services.mailgun.secret')) {
                throw new \Exception('Mailgun is not configured. Please set MAILGUN_DOMAIN and MAILGUN_SECRET environment variables.');
            }

            // Create log entry first
            $log = DB::table('communication_logs')->where('id', $logId)->first();
            
            if (!$log) {
                throw new \Exception("Log entry not found: {$logId}");
            }

            // Send email using Laravel Mail with Mailgun
            Mail::raw($content, function ($message) use ($to, $subject, $logId) {
                $message->to($to)
                        ->subject($subject)
                        ->getHeaders()
                        ->addTextHeader('X-Log-ID', $logId);
            });

            // Get Mailgun message ID from response (if available)
            // Note: Laravel Mail doesn't directly expose Mailgun message ID
            // You may need to use Mailgun SDK directly for message ID tracking
            
            // Update log status to SENT
            DB::table('communication_logs')
                ->where('id', $logId)
                ->update([
                    'status' => 'SENT',
                    'sent_at' => now(),
                    'updated_at' => now(),
                ]);

            return ['success' => true, 'messageId' => null]; // Message ID not available via Laravel Mail

        } catch (\Exception $e) {
            Log::error('Mailgun send error: ' . $e->getMessage());
            
            // Update log status to FAILED
            if (isset($logId)) {
                DB::table('communication_logs')
                    ->where('id', $logId)
                    ->update([
                        'status' => 'FAILED',
                        'status_message' => $e->getMessage(),
                        'updated_at' => now(),
                    ]);
            }
            
            throw new \Exception("Failed to send email via Mailgun: {$e->getMessage()}");
        }
    }

    /**
     * Send notification using Mailgun SDK directly (for better tracking)
     */
    public function sendEmailWithMailgunSdk(string $to, string $subject, string $content, string $logId): array
    {
        try {
            $mailgunDomain = config('services.mailgun.domain');
            $mailgunSecret = config('services.mailgun.secret');

            if (!$mailgunDomain || !$mailgunSecret) {
                throw new \Exception('Mailgun is not configured. Please set MAILGUN_DOMAIN and MAILGUN_SECRET environment variables.');
            }

            // Use Mailgun HTTP API directly
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, "https://api.mailgun.net/v3/{$mailgunDomain}/messages");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_USERPWD, "api:{$mailgunSecret}");
            curl_setopt($ch, CURLOPT_POSTFIELDS, [
                'from' => config('mail.from.address', "noreply@{$mailgunDomain}"),
                'to' => $to,
                'subject' => $subject,
                'html' => $content,
                'h:X-Log-ID' => $logId,
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200) {
                $error = json_decode($response, true);
                throw new \Exception($error['message'] ?? 'Mailgun API error');
            }

            $result = json_decode($response, true);
            $messageId = $result['id'] ?? null;

            // Update log with Mailgun message ID
            $metadata = json_decode(DB::table('communication_logs')->where('id', $logId)->value('metadata') ?? '{}', true);
            $metadata['mailgun_message_id'] = $messageId;

            DB::table('communication_logs')
                ->where('id', $logId)
                ->update([
                    'status' => 'SENT',
                    'sent_at' => now(),
                    'metadata' => json_encode($metadata),
                    'updated_at' => now(),
                ]);

            return ['success' => true, 'messageId' => $messageId];

        } catch (\Exception $e) {
            Log::error('Mailgun SDK send error: ' . $e->getMessage());
            
            DB::table('communication_logs')
                ->where('id', $logId)
                ->update([
                    'status' => 'FAILED',
                    'status_message' => $e->getMessage(),
                    'updated_at' => now(),
                ]);
            
            throw new \Exception("Failed to send email via Mailgun: {$e->getMessage()}");
        }
    }
}

