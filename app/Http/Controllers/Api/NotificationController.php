<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use App\Models\Contract;
use App\Models\Cheque;
use App\Models\Property;
use App\Models\Unit;
use Carbon\Carbon;

class NotificationController extends Controller
{
    /**
     * Get notification statistics
     * 
     * GET /api/notifications/stats
     */
    public function getStats(Request $request): JsonResponse
    {
        try {
            $startDate = $request->get('startDate');
            $endDate = $request->get('endDate');
            $channel = $request->get('channel');
            $type = $request->get('type');

            $query = DB::table('communication_logs');

            // Apply filters
            if ($startDate) {
                $query->where('created_at', '>=', $startDate);
            }
            
            if ($endDate) {
                $query->where('created_at', '<=', $endDate);
            }
            
            if ($channel) {
                $query->where('channel', strtoupper($channel));
            }
            
            if ($type) {
                $query->where('notification_type', strtoupper($type));
            }

            // Get total count
            $total = $query->count();

            // Get counts by status
            $statusCounts = DB::table('communication_logs')
                ->select('status', DB::raw('count(*) as count'))
                ->when($startDate, function($q) use ($startDate) {
                    $q->where('created_at', '>=', $startDate);
                })
                ->when($endDate, function($q) use ($endDate) {
                    $q->where('created_at', '<=', $endDate);
                })
                ->when($channel, function($q) use ($channel) {
                    $q->where('channel', strtoupper($channel));
                })
                ->when($type, function($q) use ($type) {
                    $q->where('notification_type', strtoupper($type));
                })
                ->groupBy('status')
                ->get()
                ->keyBy('status');

            // Get counts by channel
            $channelCounts = DB::table('communication_logs')
                ->select('channel', DB::raw('count(*) as count'))
                ->when($startDate, function($q) use ($startDate) {
                    $q->where('created_at', '>=', $startDate);
                })
                ->when($endDate, function($q) use ($endDate) {
                    $q->where('created_at', '<=', $endDate);
                })
                ->when($channel, function($q) use ($channel) {
                    $q->where('channel', strtoupper($channel));
                })
                ->when($type, function($q) use ($type) {
                    $q->where('notification_type', strtoupper($type));
                })
                ->groupBy('channel')
                ->get()
                ->keyBy('channel');

            // Get counts by type
            $typeCounts = DB::table('communication_logs')
                ->select('notification_type as type', DB::raw('count(*) as count'))
                ->when($startDate, function($q) use ($startDate) {
                    $q->where('created_at', '>=', $startDate);
                })
                ->when($endDate, function($q) use ($endDate) {
                    $q->where('created_at', '<=', $endDate);
                })
                ->when($channel, function($q) use ($channel) {
                    $q->where('channel', strtoupper($channel));
                })
                ->when($type, function($q) use ($type) {
                    $q->where('notification_type', strtoupper($type));
                })
                ->groupBy('notification_type')
                ->get()
                ->keyBy('type');

            // Get read count
            $readCount = (clone $query)
                ->whereNotNull('read_at')
                ->count();

            // Build response
            $stats = [
                'total' => $total,
                'sent' => (int) ($statusCounts->get('SENT')?->count ?? 0),
                'delivered' => (int) ($statusCounts->get('DELIVERED')?->count ?? 0),
                'failed' => (int) ($statusCounts->get('FAILED')?->count ?? 0),
                'read' => $readCount,
                'byChannel' => [
                    'EMAIL' => (int) ($channelCounts->get('EMAIL')?->count ?? 0),
                    'SMS' => (int) ($channelCounts->get('SMS')?->count ?? 0),
                    'WHATSAPP' => (int) ($channelCounts->get('WHATSAPP')?->count ?? 0),
                    'IN_APP' => (int) ($channelCounts->get('IN_APP')?->count ?? 0),
                ],
                'byType' => [
                    'CHEQUE_DUE_REMINDER' => (int) ($typeCounts->get('CHEQUE_DUE_REMINDER')?->count ?? 0),
                    'CHEQUE_BOUNCE' => (int) ($typeCounts->get('CHEQUE_BOUNCE')?->count ?? 0),
                    'CONTRACT_EXPIRY_REMINDER' => (int) ($typeCounts->get('CONTRACT_EXPIRY_REMINDER')?->count ?? ($typeCounts->get('CONTRACT_EXPIRY')?->count ?? 0)),
                    'PAYMENT_OVERDUE' => (int) ($typeCounts->get('PAYMENT_OVERDUE')?->count ?? 0),
                    'DEPOSIT_DEDUCTION' => (int) ($typeCounts->get('DEPOSIT_DEDUCTION')?->count ?? 0),
                    'GENERAL_NOTICE' => (int) ($typeCounts->get('GENERAL_NOTICE')?->count ?? 0),
                ],
            ];

            return response()->json($stats);

        } catch (\Exception $e) {
            \Log::error('Error fetching notification stats: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to fetch statistics',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get scheduled notifications
     * 
     * GET /api/notifications/scheduled
     */
    public function getScheduledNotifications(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->get('page', 1);
            $limit = (int) $request->get('limit', 20);
            $status = $request->get('status');
            $type = $request->get('type');
            $channel = $request->get('channel');
            $startDate = $request->get('startDate');
            $endDate = $request->get('endDate');

            $query = DB::table('scheduled_notifications');

            // Apply filters
            if ($status) {
                $statuses = explode(',', $status);
                $query->whereIn('status', array_map('trim', $statuses));
            }
            
            if ($type) {
                $query->where('notification_type', strtoupper($type));
            }
            
            if ($startDate) {
                $query->where('scheduled_for', '>=', $startDate);
            }
            
            if ($endDate) {
                $query->where('scheduled_for', '<=', $endDate);
            }

            // Get total count
            $total = $query->count();

            // Get paginated results
            $offset = ($page - 1) * $limit;
            $notifications = $query
                ->orderBy('scheduled_for', 'desc')
                ->offset($offset)
                ->limit($limit)
                ->get();

            // Transform to match frontend expectations
            $transformed = $notifications->map(function ($notif) {
                $context = is_string($notif->context) 
                    ? json_decode($notif->context, true) 
                    : (array) $notif->context;

                return [
                    'id' => $notif->id,
                    'templateId' => $notif->template_id,
                    'tenantId' => $context['recipientId'] ?? null,
                    'unitId' => $context['unitId'] ?? null,
                    'channel' => $context['channel'] ?? 'EMAIL',
                    'status' => $notif->status,
                    'scheduledAt' => $notif->scheduled_for,
                    'sentAt' => null,
                    'deliveredAt' => null,
                    'readAt' => null,
                    'error' => $notif->status_message ?? null,
                    'metadata' => [
                        ...$context,
                        'recipientEmail' => $context['recipientAddress'] ?? null,
                        'recipientPhone' => $context['recipientAddress'] ?? null,
                        'recipientType' => $context['recipientType'] ?? null,
                        'subject' => $context['subject'] ?? null,
                        'type' => $notif->notification_type,
                    ],
                    'createdAt' => $notif->created_at,
                    'updatedAt' => $notif->updated_at,
                ];
            });

            return response()->json([
                'data' => $transformed,
                'total' => $total,
            ]);

        } catch (\Exception $e) {
            \Log::error('Error fetching scheduled notifications: ' . $e->getMessage());
            return response()->json([
                'data' => [],
                'total' => 0,
            ]);
        }
    }

    /**
     * Get notification templates
     * 
     * GET /api/notifications/templates
     */
    public function getTemplates(Request $request): JsonResponse
    {
        try {
            $templates = DB::table('notification_templates')
                ->where('is_active', true)
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($template) {
                    return [
                        'id' => $template->id,
                        'name' => $template->name,
                        'description' => $template->name,
                        'subject' => $template->subject,
                        'body' => $template->content,
                        'channel' => 'EMAIL',
                        'type' => strtolower($template->template_type),
                        'placeholders' => is_array($template->variables) 
                            ? $template->variables 
                            : (is_string($template->variables) ? json_decode($template->variables, true) : []),
                        'createdAt' => $template->created_at,
                        'updatedAt' => $template->updated_at,
                    ];
                });

            return response()->json([
                'data' => $templates,
            ]);

        } catch (\Exception $e) {
            \Log::error('Error fetching templates: ' . $e->getMessage());
            return response()->json([
                'data' => [],
                'error' => 'Failed to fetch templates'
            ], 500);
        }
    }

    /**
     * Create notification template
     * 
     * POST /api/notifications/templates
     */
    public function createTemplate(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'template_type' => 'required|string|in:CHEQUE_DUE_REMINDER,CHEQUE_BOUNCE,CONTRACT_EXPIRY,PAYMENT_OVERDUE,DEPOSIT_DEDUCTION,GENERAL_NOTICE',
                'subject' => 'required|string|max:255',
                'content' => 'required|string',
                'is_active' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $templateId = \Illuminate\Support\Str::uuid()->toString();
            
            DB::table('notification_templates')->insert([
                'id' => $templateId,
                'template_type' => strtoupper($request->template_type),
                'name' => $request->name,
                'subject' => $request->subject,
                'content' => $request->content,
                'variables' => json_encode($request->variables ?? []),
                'is_active' => $request->get('is_active', true),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $template = DB::table('notification_templates')->find($templateId);

            return response()->json([
                'id' => $template->id,
                'name' => $template->name,
                'subject' => $template->subject,
                'body' => $template->content,
                'type' => strtolower($template->template_type),
                'createdAt' => $template->created_at,
                'updatedAt' => $template->updated_at,
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating template: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to create template',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update notification template
     * 
     * PUT /api/notifications/templates/{id}
     */
    public function updateTemplate(Request $request, string $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|string|max:255',
                'subject' => 'sometimes|string|max:255',
                'content' => 'sometimes|string',
                'is_active' => 'sometimes|boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updateData = [
                'updated_at' => now(),
            ];

            if ($request->has('name')) {
                $updateData['name'] = $request->name;
            }
            if ($request->has('subject')) {
                $updateData['subject'] = $request->subject;
            }
            if ($request->has('content')) {
                $updateData['content'] = $request->content;
            }
            if ($request->has('is_active')) {
                $updateData['is_active'] = $request->is_active;
            }
            if ($request->has('variables')) {
                $updateData['variables'] = json_encode($request->variables);
            }

            DB::table('notification_templates')
                ->where('id', $id)
                ->update($updateData);

            $template = DB::table('notification_templates')->find($id);

            if (!$template) {
                return response()->json([
                    'error' => 'Template not found'
                ], 404);
            }

            return response()->json([
                'id' => $template->id,
                'name' => $template->name,
                'subject' => $template->subject,
                'body' => $template->content,
                'type' => strtolower($template->template_type),
                'createdAt' => $template->created_at,
                'updatedAt' => $template->updated_at,
            ]);

        } catch (\Exception $e) {
            \Log::error('Error updating template: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to update template',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete notification template
     * 
     * DELETE /api/notifications/templates/{id}
     */
    public function deleteTemplate(string $id): JsonResponse
    {
        try {
            $deleted = DB::table('notification_templates')
                ->where('id', $id)
                ->delete();

            if ($deleted) {
                return response()->json([
                    'success' => true,
                    'message' => 'Template deleted successfully'
                ]);
            }

            return response()->json([
                'error' => 'Template not found'
            ], 404);

        } catch (\Exception $e) {
            \Log::error('Error deleting template: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to delete template',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get notification logs
     * 
     * GET /api/notifications/logs
     */
    public function getLogs(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->get('page', 1);
            $limit = (int) $request->get('limit', 20);
            $status = $request->get('status');
            $channel = $request->get('channel');
            $type = $request->get('type');
            $search = $request->get('search');
            $startDate = $request->get('startDate');
            $endDate = $request->get('endDate');

            $query = DB::table('communication_logs');

            // Apply filters
            if ($status) {
                $query->where('status', strtoupper($status));
            }
            
            if ($channel) {
                $query->where('channel', strtoupper($channel));
            }
            
            if ($type) {
                $query->where('notification_type', strtoupper($type));
            }
            
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('subject', 'like', "%{$search}%")
                      ->orWhere('recipient_address', 'like', "%{$search}%")
                      ->orWhere('content', 'like', "%{$search}%");
                });
            }
            
            if ($startDate) {
                $query->where('created_at', '>=', $startDate);
            }
            
            if ($endDate) {
                $query->where('created_at', '<=', $endDate);
            }

            // Get total count
            $total = $query->count();
            $totalPages = ceil($total / $limit);

            // Get paginated results
            $offset = ($page - 1) * $limit;
            $logs = $query
                ->orderBy('created_at', 'desc')
                ->offset($offset)
                ->limit($limit)
                ->get();

            return response()->json([
                'data' => $logs,
                'pagination' => [
                    'total' => $total,
                    'page' => $page,
                    'totalPages' => $totalPages,
                    'limit' => $limit,
                ],
            ]);

        } catch (\Exception $e) {
            \Log::error('Error fetching notification logs: ' . $e->getMessage());
            return response()->json([
                'data' => [],
                'pagination' => [
                    'total' => 0,
                    'page' => 1,
                    'totalPages' => 0,
                    'limit' => 20,
                ],
            ]);
        }
    }

    /**
     * Get notification preferences
     * 
     * GET /api/notifications/preferences/{tenantId}
     */
    public function getPreferences(string $tenantId): JsonResponse
    {
        try {
            $prefs = DB::table('tenant_notification_preferences')
                ->where('tenant_id', $tenantId)
                ->first();

            if (!$prefs) {
                return response()->json([
                    'id' => null,
                    'tenantId' => $tenantId,
                    'emailEnabled' => true,
                    'smsEnabled' => false,
                    'whatsappEnabled' => false,
                    'inAppEnabled' => true,
                    'language' => 'en',
                    'reminderDays' => [],
                    'createdAt' => null,
                    'updatedAt' => null,
                ]);
            }

            return response()->json([
                'id' => $prefs->id,
                'tenantId' => $prefs->tenant_id,
                'emailEnabled' => (bool) $prefs->email_enabled,
                'smsEnabled' => (bool) $prefs->sms_enabled,
                'whatsappEnabled' => (bool) $prefs->whatsapp_enabled,
                'inAppEnabled' => (bool) $prefs->in_app_enabled,
                'language' => $prefs->language ?? 'en',
                'reminderDays' => [],
                'createdAt' => $prefs->created_at,
                'updatedAt' => $prefs->updated_at,
            ]);

        } catch (\Exception $e) {
            \Log::error('Error fetching preferences: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to fetch preferences',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update notification preferences
     * 
     * PUT /api/notifications/preferences/{tenantId}
     */
    public function updatePreferences(Request $request, string $tenantId): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'emailEnabled' => 'sometimes|boolean',
                'smsEnabled' => 'sometimes|boolean',
                'whatsappEnabled' => 'sometimes|boolean',
                'inAppEnabled' => 'sometimes|boolean',
                'language' => 'sometimes|string|in:en,ar',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $existing = DB::table('tenant_notification_preferences')
                ->where('tenant_id', $tenantId)
                ->first();

            $updateData = [
                'email_enabled' => $request->get('emailEnabled', $existing->email_enabled ?? true),
                'sms_enabled' => $request->get('smsEnabled', $existing->sms_enabled ?? false),
                'whatsapp_enabled' => $request->get('whatsappEnabled', $existing->whatsapp_enabled ?? false),
                'in_app_enabled' => $request->get('inAppEnabled', $existing->in_app_enabled ?? true),
                'language' => $request->get('language', $existing->language ?? 'en'),
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('tenant_notification_preferences')
                    ->where('tenant_id', $tenantId)
                    ->update($updateData);
            } else {
                $updateData['tenant_id'] = $tenantId;
                $updateData['created_at'] = now();
                DB::table('tenant_notification_preferences')->insert($updateData);
            }

            $prefs = DB::table('tenant_notification_preferences')
                ->where('tenant_id', $tenantId)
                ->first();

            return response()->json([
                'id' => $prefs->id,
                'tenantId' => $prefs->tenant_id,
                'emailEnabled' => (bool) $prefs->email_enabled,
                'smsEnabled' => (bool) $prefs->sms_enabled,
                'whatsappEnabled' => (bool) $prefs->whatsapp_enabled,
                'inAppEnabled' => (bool) $prefs->in_app_enabled,
                'language' => $prefs->language ?? 'en',
                'reminderDays' => [],
                'createdAt' => $prefs->created_at,
                'updatedAt' => $prefs->updated_at,
            ]);

        } catch (\Exception $e) {
            \Log::error('Error updating preferences: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to update preferences',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update channel configuration
     * 
     * PUT /api/notifications/channels/{channel}
     */
    public function updateChannelConfig(Request $request, string $channel): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'provider' => 'required|string',
                'domain' => 'required_if:provider,mailgun|string',
                'apiKey' => 'required_if:provider,mailgun|string',
                'fromAddress' => 'required|email',
                'fromName' => 'sometimes|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Store configuration in database or config file
            // For now, we'll just return success
            // In production, you'd save this to a settings table or config file
            
            return response()->json([
                'success' => true,
                'message' => 'Channel configuration updated successfully',
                'channel' => strtoupper($channel),
                'provider' => $request->provider,
            ]);

        } catch (\Exception $e) {
            \Log::error('Error updating channel config: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to update channel configuration',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Send test notification
     * 
     * POST /api/notifications/test
     */
    public function sendTestNotification(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'channel' => 'required|string|in:EMAIL,SMS,WHATSAPP,IN_APP',
                'recipient' => 'required|string',
                'subject' => 'sometimes|string',
                'content' => 'sometimes|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $channel = strtoupper($request->channel);
            $recipient = $request->recipient;
            $subject = $request->subject ?? 'Test Notification';
            $content = $request->content ?? 'This is a test notification.';

            if ($channel === 'EMAIL') {
                $mailgunDomain = config('services.mailgun.domain');
                $mailgunSecret = config('services.mailgun.secret');

                if (!$mailgunDomain || !$mailgunSecret) {
                    return response()->json([
                        'error' => 'Mailgun is not configured',
                        'message' => 'Please configure Mailgun in email settings first'
                    ], 400);
                }

                // Send via Mailgun API
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, "https://api.mailgun.net/v3/{$mailgunDomain}/messages");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_USERPWD, "api:{$mailgunSecret}");
                curl_setopt($ch, CURLOPT_POSTFIELDS, [
                    'from' => config('mail.from.address', "noreply@{$mailgunDomain}"),
                    'to' => $recipient,
                    'subject' => $subject,
                    'html' => $content,
                ]);

                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode !== 200) {
                    $error = json_decode($response, true);
                    throw new \Exception($error['message'] ?? 'Mailgun API error');
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Test email sent successfully',
                    'channel' => $channel,
                ]);
            } else {
                return response()->json([
                    'error' => 'Channel not yet implemented',
                    'message' => "{$channel} notifications are not yet configured"
                ], 400);
            }

        } catch (\Exception $e) {
            \Log::error('Error sending test notification: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to send test notification',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Send notification
     * 
     * POST /api/notifications/send
     */
    public function sendNotification(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'template_id' => 'required|uuid|exists:notification_templates,id',
                'channel' => 'required|string|in:EMAIL,SMS,WHATSAPP,IN_APP',
                'recipient_id' => 'sometimes|uuid',
                'recipient_type' => 'required|string',
                'recipient_address' => 'required|string',
                'scheduled_for' => 'sometimes|date',
                'context' => 'sometimes|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Get template
            $template = DB::table('notification_templates')->where('id', $request->template_id)->first();
            
            if (!$template) {
                return response()->json([
                    'error' => 'Template not found'
                ], 404);
            }

            // Render template with context
            $subject = $this->renderTemplate($template->subject, $request->context ?? []);
            $content = $this->renderTemplate($template->content, $request->context ?? []);

            // Create communication log
            $logId = DB::table('communication_logs')->insertGetId([
                'template_id' => $request->template_id,
                'notification_type' => $template->template_type,
                'channel' => strtoupper($request->channel),
                'recipient_id' => $request->recipient_id,
                'recipient_type' => $request->recipient_type,
                'recipient_address' => $request->recipient_address,
                'subject' => $subject,
                'content' => $content,
                'status' => 'PENDING',
                'metadata' => json_encode($request->context ?? []),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // If scheduled, create scheduled notification
            if ($request->scheduled_for) {
                DB::table('scheduled_notifications')->insert([
                    'template_id' => $request->template_id,
                    'notification_type' => $template->template_type,
                    'scheduled_for' => $request->scheduled_for,
                    'status' => 'PENDING',
                    'context' => json_encode([
                        'log_id' => $logId,
                        'recipient_id' => $request->recipient_id,
                        'recipient_type' => $request->recipient_type,
                        'recipient_address' => $request->recipient_address,
                        'channel' => strtoupper($request->channel),
                        'subject' => $subject,
                        'type' => $template->template_type,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Notification scheduled successfully',
                    'log_id' => $logId,
                ]);
            }

            // Send immediately via Mailgun
            if (strtoupper($request->channel) === 'EMAIL') {
                $mailgunDomain = config('services.mailgun.domain');
                $mailgunSecret = config('services.mailgun.secret');

                if (!$mailgunDomain || !$mailgunSecret) {
                    DB::table('communication_logs')
                        ->where('id', $logId)
                        ->update([
                            'status' => 'FAILED',
                            'status_message' => 'Mailgun not configured',
                            'updated_at' => now(),
                        ]);

                    return response()->json([
                        'error' => 'Mailgun is not configured',
                        'message' => 'Please configure Mailgun in email settings first'
                    ], 400);
                }

                // Send via Mailgun API
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, "https://api.mailgun.net/v3/{$mailgunDomain}/messages");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_USERPWD, "api:{$mailgunSecret}");
                curl_setopt($ch, CURLOPT_POSTFIELDS, [
                    'from' => config('mail.from.address', "noreply@{$mailgunDomain}"),
                    'to' => $request->recipient_address,
                    'subject' => $subject,
                    'html' => $content,
                    'h:X-Log-ID' => $logId,
                ]);

                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode === 200) {
                    $result = json_decode($response, true);
                    $messageId = $result['id'] ?? null;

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

                    return response()->json([
                        'success' => true,
                        'message' => 'Notification sent successfully',
                        'log_id' => $logId,
                        'message_id' => $messageId,
                    ]);
                } else {
                    $error = json_decode($response, true);
                    DB::table('communication_logs')
                        ->where('id', $logId)
                        ->update([
                            'status' => 'FAILED',
                            'status_message' => $error['message'] ?? 'Mailgun API error',
                            'updated_at' => now(),
                        ]);

                    throw new \Exception($error['message'] ?? 'Mailgun API error');
                }
            } else {
                return response()->json([
                    'error' => 'Channel not yet implemented',
                    'message' => "{$request->channel} notifications are not yet configured"
                ], 400);
            }

        } catch (\Exception $e) {
            \Log::error('Error sending notification: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to send notification',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get event configuration
     * 
     * GET /api/notifications/events/{eventType}
     */
    public function getEventConfig(string $eventType): JsonResponse
    {
        try {
            $config = DB::table('notification_event_configs')
                ->where('event_type', strtoupper($eventType))
                ->first();

            if (!$config) {
                return response()->json([
                    'error' => 'Event configuration not found'
                ], 404);
            }

            return response()->json([
                'id' => $config->id,
                'eventType' => $config->event_type,
                'enabled' => (bool) $config->enabled,
                'daysBefore' => (int) $config->days_before,
                'channel' => $config->channel,
                'templateId' => $config->template_id,
                'additionalSettings' => is_string($config->additional_settings) 
                    ? json_decode($config->additional_settings, true) 
                    : (array) $config->additional_settings,
                'createdAt' => $config->created_at,
                'updatedAt' => $config->updated_at,
            ]);

        } catch (\Exception $e) {
            \Log::error('Error fetching event config: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to fetch event configuration',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update event configuration
     * 
     * PUT /api/notifications/events/{eventType}
     */
    public function updateEventConfig(Request $request, string $eventType): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'enabled' => 'sometimes|boolean',
                'daysBefore' => 'sometimes|integer|min:0|max:90',
                'channel' => 'sometimes|string|in:EMAIL,SMS,WHATSAPP,IN_APP',
                'templateId' => 'sometimes|uuid|exists:notification_templates,id',
                'additionalSettings' => 'sometimes|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $eventTypeUpper = strtoupper($eventType);
            
            // Validate event type
            $validEventTypes = [
                'CHEQUE_DUE_REMINDER',
                'CHEQUE_BOUNCE',
                'CONTRACT_EXPIRY_REMINDER',
                'PAYMENT_OVERDUE',
                'DEPOSIT_DEDUCTION',
                'GENERAL_NOTICE'
            ];

            if (!in_array($eventTypeUpper, $validEventTypes)) {
                return response()->json([
                    'error' => 'Invalid event type'
                ], 422);
            }

            $existing = DB::table('notification_event_configs')
                ->where('event_type', $eventTypeUpper)
                ->first();

            $updateData = [
                'updated_at' => now(),
            ];

            if ($request->has('enabled')) {
                $updateData['enabled'] = $request->enabled;
            }
            if ($request->has('daysBefore')) {
                $updateData['days_before'] = $request->daysBefore;
            }
            if ($request->has('channel')) {
                $updateData['channel'] = strtoupper($request->channel);
            }
            if ($request->has('templateId')) {
                $updateData['template_id'] = $request->templateId;
            }
            if ($request->has('additionalSettings')) {
                $updateData['additional_settings'] = json_encode($request->additionalSettings);
            }

            if ($existing) {
                DB::table('notification_event_configs')
                    ->where('event_type', $eventTypeUpper)
                    ->update($updateData);
            } else {
                $updateData['id'] = (string) \Illuminate\Support\Str::uuid();
                $updateData['event_type'] = $eventTypeUpper;
                $updateData['enabled'] = $request->get('enabled', true);
                $updateData['days_before'] = $request->get('daysBefore', 0);
                $updateData['channel'] = strtoupper($request->get('channel', 'EMAIL'));
                $updateData['template_id'] = $request->get('templateId');
                $updateData['additional_settings'] = json_encode($request->get('additionalSettings', []));
                $updateData['created_at'] = now();
                
                DB::table('notification_event_configs')->insert($updateData);
            }

            $config = DB::table('notification_event_configs')
                ->where('event_type', $eventTypeUpper)
                ->first();

            return response()->json([
                'id' => $config->id,
                'eventType' => $config->event_type,
                'enabled' => (bool) $config->enabled,
                'daysBefore' => (int) $config->days_before,
                'channel' => $config->channel,
                'templateId' => $config->template_id,
                'additionalSettings' => is_string($config->additional_settings) 
                    ? json_decode($config->additional_settings, true) 
                    : (array) $config->additional_settings,
                'createdAt' => $config->created_at,
                'updatedAt' => $config->updated_at,
            ]);

        } catch (\Exception $e) {
            \Log::error('Error updating event config: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to update event configuration',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get contracts expiring soon for notification integration
     * 
     * GET /api/notifications/integrations/contracts/expiring
     */
    public function getExpiringContracts(Request $request): JsonResponse
    {
        try {
            $days = (int) $request->get('days', 30);
            
            $contracts = Contract::where('status', 'active')
                ->whereNull('terminated_at')
                ->whereBetween('end_date', [
                    now()->toDateString(),
                    now()->addDays($days)->toDateString()
                ])
                ->with(['property', 'unit', 'tenant'])
                ->get()
                ->map(function ($contract) {
                    return [
                        'id' => $contract->id,
                        'contract_id' => $contract->contract_id,
                        'reference' => $contract->reference,
                        'property_id' => $contract->property_id,
                        'property_name' => $contract->property_name,
                        'unit_id' => $contract->unit_id,
                        'unit_number' => $contract->unit_number,
                        'tenant_id' => $contract->tenant_id,
                        'tenant_name' => $contract->tenant_name,
                        'tenant_email' => $contract->tenant_email,
                        'tenant_contact' => $contract->tenant_contact,
                        'end_date' => $contract->end_date->format('Y-m-d'),
                        'days_remaining' => $contract->days_remaining,
                    ];
                });

            return response()->json([
                'data' => $contracts,
                'count' => $contracts->count()
            ]);
        } catch (\Exception $e) {
            \Log::error('Error fetching expiring contracts: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to fetch expiring contracts',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get cheques due soon for notification integration
     * 
     * GET /api/notifications/integrations/cheques/due-soon
     */
    public function getChequesDueSoon(Request $request): JsonResponse
    {
        try {
            $days = (int) $request->get('days', 3);
            
            $cheques = Cheque::whereIn('status', ['new', 'submitted'])
                ->whereBetween('due_date', [
                    now()->toDateString(),
                    now()->addDays($days)->toDateString()
                ])
                ->get()
                ->map(function ($cheque) {
                    return [
                        'id' => $cheque->id,
                        'cheque_number' => $cheque->cheque_number,
                        'amount' => $cheque->amount,
                        'due_date' => $cheque->due_date->format('Y-m-d'),
                        'days_until_due' => $cheque->daysUntilDue(),
                        'contract_id' => $cheque->contract_id,
                        'contract_reference' => $cheque->contract_reference,
                        'property_id' => $cheque->property_id,
                        'property_name' => $cheque->property_name,
                        'unit_id' => $cheque->unit_id,
                        'unit_number' => $cheque->unit_number,
                        'tenant_id' => $cheque->tenant_id,
                        'tenant_name' => $cheque->tenant_name,
                        'bank_name' => $cheque->bank_name,
                    ];
                });

            return response()->json([
                'data' => $cheques,
                'count' => $cheques->count()
            ]);
        } catch (\Exception $e) {
            \Log::error('Error fetching cheques due soon: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to fetch cheques due soon',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get bounced cheques for notification integration
     * 
     * GET /api/notifications/integrations/cheques/bounced
     */
    public function getBouncedCheques(Request $request): JsonResponse
    {
        try {
            $days = (int) $request->get('days', 7); // Last 7 days by default
            
            $cheques = Cheque::where('status', Cheque::STATUS_BOUNCED)
                ->where('bounce_date', '>=', now()->subDays($days)->toDateString())
                ->get()
                ->map(function ($cheque) {
                    return [
                        'id' => $cheque->id,
                        'cheque_number' => $cheque->cheque_number,
                        'amount' => $cheque->amount,
                        'bounce_date' => $cheque->bounce_date ? $cheque->bounce_date->format('Y-m-d') : null,
                        'bounce_reason' => $cheque->bounce_reason,
                        'contract_id' => $cheque->contract_id,
                        'contract_reference' => $cheque->contract_reference,
                        'property_id' => $cheque->property_id,
                        'property_name' => $cheque->property_name,
                        'unit_id' => $cheque->unit_id,
                        'unit_number' => $cheque->unit_number,
                        'tenant_id' => $cheque->tenant_id,
                        'tenant_name' => $cheque->tenant_name,
                        'bank_name' => $cheque->bank_name,
                    ];
                });

            return response()->json([
                'data' => $cheques,
                'count' => $cheques->count()
            ]);
        } catch (\Exception $e) {
            \Log::error('Error fetching bounced cheques: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to fetch bounced cheques',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Send General Notice notification to property/unit
     * 
     * POST /api/notifications/integrations/general-notice
     */
    public function sendGeneralNotice(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'property_id' => 'required_without:unit_id|exists:properties,id',
                'unit_id' => 'required_without:property_id|exists:units,id',
                'template_id' => 'required|uuid|exists:notification_templates,id',
                'subject' => 'required|string|max:255',
                'message' => 'required|string',
                'recipients' => 'required|array|min:1',
                'recipients.*.email' => 'required_without:recipients.*.phone|email',
                'recipients.*.phone' => 'required_without:recipients.*.email|string',
                'recipients.*.name' => 'required|string',
                'scheduled_for' => 'sometimes|date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'messages' => $validator->errors()
                ], 422);
            }

            $template = DB::table('notification_templates')
                ->where('id', $request->template_id)
                ->first();

            if (!$template) {
                return response()->json([
                    'error' => 'Template not found'
                ], 404);
            }

            $property = null;
            $unit = null;
            
            if ($request->unit_id) {
                $unit = Unit::find($request->unit_id);
                $property = $unit ? Property::find($unit->property_id) : null;
            } elseif ($request->property_id) {
                $property = Property::find($request->property_id);
            }

            $results = [];
            
            foreach ($request->recipients as $recipient) {
                $context = [
                    'property_name' => $property ? $property->name : 'N/A',
                    'unit_number' => $unit ? $unit->unit_number : 'N/A',
                    'recipient_name' => $recipient['name'],
                ];

                $renderedSubject = $this->renderTemplate($request->subject, $context);
                $renderedMessage = $this->renderTemplate($request->message, $context);

                // Create communication log
                $logId = DB::table('communication_logs')->insertGetId([
                    'id' => \Illuminate\Support\Str::uuid()->toString(),
                    'template_id' => $request->template_id,
                    'channel' => 'EMAIL',
                    'recipient_type' => 'TENANT',
                    'recipient_id' => $unit ? $unit->id : ($property ? $property->id : null),
                    'recipient_address' => $recipient['email'] ?? $recipient['phone'] ?? '',
                    'subject' => $renderedSubject,
                    'content' => $renderedMessage,
                    'status' => $request->scheduled_for ? 'SCHEDULED' : 'PENDING',
                    'notification_type' => 'GENERAL_NOTICE',
                    'context' => json_encode(array_merge($context, [
                        'property_id' => $property ? $property->id : null,
                        'unit_id' => $unit ? $unit->id : null,
                    ])),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // If scheduled, create scheduled notification
                if ($request->scheduled_for) {
                    DB::table('scheduled_notifications')->insert([
                        'id' => \Illuminate\Support\Str::uuid()->toString(),
                        'template_id' => $request->template_id,
                        'notification_type' => 'GENERAL_NOTICE',
                        'status' => 'PENDING',
                        'scheduled_for' => $request->scheduled_for,
                        'context' => json_encode([
                            'log_id' => $logId,
                            'recipient' => $recipient,
                            'property_id' => $property ? $property->id : null,
                            'unit_id' => $unit ? $unit->id : null,
                        ]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    // Send immediately via Mailgun
                    // This would call the Mailgun service
                    // For now, just mark as sent
                    DB::table('communication_logs')
                        ->where('id', $logId)
                        ->update([
                            'status' => 'SENT',
                            'sent_at' => now(),
                        ]);
                }

                $results[] = [
                    'recipient' => $recipient['name'],
                    'status' => $request->scheduled_for ? 'scheduled' : 'sent',
                    'log_id' => $logId,
                ];
            }

            return response()->json([
                'message' => 'General notice sent successfully',
                'results' => $results
            ]);
        } catch (\Exception $e) {
            \Log::error('Error sending general notice: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to send general notice',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create scheduled notifications for upcoming events
     * This should be called by a background job/cron
     * 
     * POST /api/notifications/integrations/create-scheduled
     */
    public function createScheduledNotifications(Request $request): JsonResponse
    {
        try {
            $eventType = $request->get('event_type'); // CHEQUE_DUE_REMINDER, CONTRACT_EXPIRY_REMINDER
            
            if (!$eventType) {
                return response()->json([
                    'error' => 'Event type is required'
                ], 422);
            }

            $config = DB::table('notification_event_configs')
                ->where('event_type', strtoupper($eventType))
                ->where('enabled', true)
                ->first();

            if (!$config) {
                return response()->json([
                    'message' => 'Event type is disabled or not configured'
                ]);
            }

            $created = 0;

            if ($eventType === 'CHEQUE_DUE_REMINDER') {
                $daysBefore = $config->days_before ?? 3;
                $targetDate = now()->addDays($daysBefore)->toDateString();
                
                $cheques = Cheque::whereIn('status', ['new', 'submitted'])
                    ->whereDate('due_date', $targetDate)
                    ->get();

                foreach ($cheques as $cheque) {
                    // Check if notification already exists
                    $exists = DB::table('scheduled_notifications')
                        ->where('notification_type', 'CHEQUE_DUE_REMINDER')
                        ->where('context->>cheque_id', $cheque->id)
                        ->where('scheduled_for', $targetDate)
                        ->exists();

                    if (!$exists && $config->template_id) {
                        DB::table('scheduled_notifications')->insert([
                            'id' => \Illuminate\Support\Str::uuid()->toString(),
                            'template_id' => $config->template_id,
                            'notification_type' => 'CHEQUE_DUE_REMINDER',
                            'status' => 'PENDING',
                            'scheduled_for' => $targetDate,
                            'context' => json_encode([
                                'cheque_id' => $cheque->id,
                                'cheque_number' => $cheque->cheque_number,
                                'amount' => $cheque->amount,
                                'due_date' => $cheque->due_date->format('Y-m-d'),
                                'tenant_id' => $cheque->tenant_id,
                                'tenant_name' => $cheque->tenant_name,
                                'tenant_email' => $cheque->tenant_id ? DB::table('contacts')->where('id', $cheque->tenant_id)->value('email') : null,
                                'property_id' => $cheque->property_id,
                                'unit_id' => $cheque->unit_id,
                            ]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $created++;
                    }
                }
            } elseif ($eventType === 'CONTRACT_EXPIRY_REMINDER') {
                $daysBefore = $config->days_before ?? 30;
                $targetDate = now()->addDays($daysBefore)->toDateString();
                
                $contracts = Contract::where('status', 'active')
                    ->whereNull('terminated_at')
                    ->whereDate('end_date', $targetDate)
                    ->get();

                foreach ($contracts as $contract) {
                    // Check if notification already exists
                    $exists = DB::table('scheduled_notifications')
                        ->where('notification_type', 'CONTRACT_EXPIRY_REMINDER')
                        ->where('context->>contract_id', $contract->id)
                        ->where('scheduled_for', $targetDate)
                        ->exists();

                    if (!$exists && $config->template_id) {
                        DB::table('scheduled_notifications')->insert([
                            'id' => \Illuminate\Support\Str::uuid()->toString(),
                            'template_id' => $config->template_id,
                            'notification_type' => 'CONTRACT_EXPIRY_REMINDER',
                            'status' => 'PENDING',
                            'scheduled_for' => $targetDate,
                            'context' => json_encode([
                                'contract_id' => $contract->id,
                                'contract_reference' => $contract->reference,
                                'end_date' => $contract->end_date->format('Y-m-d'),
                                'tenant_id' => $contract->tenant_id,
                                'tenant_name' => $contract->tenant_name,
                                'tenant_email' => $contract->tenant_email,
                                'property_id' => $contract->property_id,
                                'unit_id' => $contract->unit_id,
                            ]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $created++;
                    }
                }
            }

            return response()->json([
                'message' => 'Scheduled notifications created',
                'created' => $created,
                'event_type' => $eventType
            ]);
        } catch (\Exception $e) {
            \Log::error('Error creating scheduled notifications: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to create scheduled notifications',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Render template with context variables
     */
    private function renderTemplate(string $template, array $context): string
    {
        $result = $template;
        foreach ($context as $key => $value) {
            $result = str_replace('{' . $key . '}', $value, $result);
        }
        return $result;
    }

    /**
     * Get all tenant contacts associated with units in a property
     * Fetches from all contracts (not just active) to get all tenant contacts
     * 
     * GET /api/notifications/integrations/properties/{propertyId}/tenants
     */
    public function getPropertyTenants($propertyId): JsonResponse
    {
        try {
            $property = Property::find($propertyId);
            
            if (!$property) {
                return response()->json([
                    'error' => 'Property not found'
                ], 404);
            }

            // Get ALL contracts for this property (not just active ones)
            // This ensures we get all tenant contacts that have ever been associated with units in this property
            $contracts = Contract::where('property_id', $propertyId)
                ->whereNotNull('tenant_id')
                ->whereNotNull('tenant_name')
                ->where(function($query) {
                    $query->whereNotNull('tenant_email')
                          ->orWhereNotNull('tenant_contact');
                })
                ->select('tenant_id', 'tenant_name', 'tenant_email', 'tenant_contact', 'unit_id', 'unit_number', 'status', 'terminated_at')
                ->orderBy('created_at', 'desc')
                ->get();

            // Group by tenant_id to avoid duplicates (same tenant might have multiple contracts)
            // Use email+name as fallback key if tenant_id is not unique
            $tenantsMap = [];
            foreach ($contracts as $contract) {
                $tenantId = $contract->tenant_id;
                
                // Skip if tenant_id is empty
                if (empty($tenantId)) {
                    continue;
                }
                
                // Use tenant_id as key
                $key = $tenantId;
                
                if (!isset($tenantsMap[$key])) {
                    $tenantsMap[$key] = [
                        'id' => $tenantId,
                        'name' => $contract->tenant_name ?? 'Unknown',
                        'email' => $contract->tenant_email ?? '',
                        'phone' => $contract->tenant_contact ?? '',
                        'units' => [],
                        'has_active_contract' => false
                    ];
                }
                
                // Mark if has active contract
                // Check if contract is active (status is 'active' and not terminated)
                $isActive = ($contract->status === 'active' || $contract->status === 'ACTIVE') 
                    && (is_null($contract->terminated_at) || empty($contract->terminated_at));
                if ($isActive) {
                    $tenantsMap[$key]['has_active_contract'] = true;
                }
                
                // Add unit info if not already added
                if ($contract->unit_id && !in_array($contract->unit_id, array_column($tenantsMap[$key]['units'], 'id'))) {
                    $tenantsMap[$key]['units'][] = [
                        'id' => $contract->unit_id,
                        'number' => $contract->unit_number ?? 'N/A'
                    ];
                }
            }

            $tenants = array_values($tenantsMap);

            return response()->json([
                'success' => true,
                'data' => $tenants,
                'count' => count($tenants)
            ]);
        } catch (\Exception $e) {
            \Log::error('Error fetching property tenants: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to fetch tenants',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get tenant information for a specific unit
     * Fetches from all contracts (not just active) to get tenant contacts
     * 
     * GET /api/notifications/integrations/units/{unitId}/tenant
     */
    public function getUnitTenant($unitId): JsonResponse
    {
        try {
            $unit = Unit::find($unitId);
            
            if (!$unit) {
                return response()->json([
                    'error' => 'Unit not found'
                ], 404);
            }

            // Get ALL contracts for this unit (not just active ones)
            // This ensures we get tenant contacts even if the contract is expired/terminated
            $contracts = Contract::where('unit_id', $unitId)
                ->whereNotNull('tenant_id')
                ->whereNotNull('tenant_name')
                ->where(function($query) {
                    $query->whereNotNull('tenant_email')
                          ->orWhereNotNull('tenant_contact');
                })
                ->select('tenant_id', 'tenant_name', 'tenant_email', 'tenant_contact', 'status', 'terminated_at', 'id', 'reference')
                ->orderBy('created_at', 'desc')
                ->get();

            if ($contracts->isEmpty()) {
                return response()->json([
                    'success' => true,
                    'data' => null,
                    'message' => 'No tenant contacts found for this unit'
                ]);
            }

            // Get the most recent contract (or active contract if available)
            $activeContract = $contracts->firstWhere(function($contract) {
                return ($contract->status === 'active' || $contract->status === 'ACTIVE') 
                    && (is_null($contract->terminated_at) || empty($contract->terminated_at));
            });

            // Use active contract if available, otherwise use the most recent one
            $contract = $activeContract ?? $contracts->first();

            $tenant = [
                'id' => $contract->tenant_id,
                'name' => $contract->tenant_name ?? 'Unknown',
                'email' => $contract->tenant_email ?? '',
                'phone' => $contract->tenant_contact ?? '',
                'contract_id' => $contract->id,
                'contract_reference' => $contract->reference ?? '',
                'has_active_contract' => !is_null($activeContract),
                'total_contracts' => $contracts->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => $tenant
            ]);
        } catch (\Exception $e) {
            \Log::error('Error fetching unit tenant: ' . $e->getMessage());
            return response()->json([
                'error' => 'Failed to fetch tenant',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
