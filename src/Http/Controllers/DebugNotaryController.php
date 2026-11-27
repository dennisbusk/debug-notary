<?php

namespace Dennisbusk\DebugNotary\Http\Controllers;

use App\Models\User;
use Carbon\Carbon;
use Dennisbusk\DebugNotary\Facades\DebugNotary;
use Dennisbusk\DebugNotary\Http\Concerns\AuthorizesDebugNotaryAccess;
use Dennisbusk\DebugNotary\Models\BugMuteRule;
use Dennisbusk\DebugNotary\Models\RecordedBug;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DebugNotaryController extends Controller
{
    use AuthorizesDebugNotaryAccess;

    public function index(Request $request)
    {
        $this->authorizeDebugNotaryAccess();

        return view('debug-notary::index');
    }

    public function show($id)
    {
        $this->authorizeDebugNotaryAccess();

        return view('debug-notary::show', ['id' => $id]);
    }

    public function storeNotary(Request $request)
    {
        // If it's a JS error logging or manual report via JSON
        if ($request->isJson()) {
            $data = $request->validate([
                'log_type' => ['required', 'in:javascript,manual'],
                'message' => ['nullable', 'string'],
                'file' => ['nullable', 'string', 'max:2048'],
                'line' => ['nullable', 'integer', 'min:0'],
                'severity' => ['nullable', 'string', 'in:'.implode(',', array_keys(RecordedBug::LEVELS))],
                'url' => ['nullable', 'string', 'max:2048'],
                'browser_data' => ['nullable', 'array'],
                'browser_data.stack' => ['nullable', 'string'],
                'note' => ['nullable', 'string'],
                'tags' => ['nullable', 'array'],
                'tags.*' => ['string'],
                'screenshot' => ['nullable', 'string', 'max:10000000'],
                'attachment' => ['nullable', 'string', 'max:10000000'],
                'attachment_name' => ['nullable', 'string', 'max:255'],
            ]);

            $logType = $data['log_type'];
            $message = $data['message'] ?? 'Log report.';
            $file = $data['file'] ?? 'browser';
            $line = $data['line'] ?? 0;
            $severity = $data['severity'] ?? 'error';
            $browserData = $data['browser_data'] ?? [];
            $userContext = DebugNotary::resolveUserContext();

            if (BugMuteRule::matches($message, $file, $line, $userContext)) {
                return response()->json(['success' => true]);
            }

            $hash = RecordedBug::generateHash($message, $file, $line);

            $bug = RecordedBug::firstOrNew(['hash' => $hash]);
            $isNew = ! $bug->exists;

            if ($isNew) {
                $bug->message = $message;
                $bug->file = $file;
                $bug->line = $line;
                $bug->log_type = $logType;
                $bug->severity = $severity;
            }

            $bug->url = $data['url'] ?? $request->fullUrl();
            $bug->last_seen_at = now();
            $bug->count += 1;
            $bug->user_id = (! empty($userContext['user_id'])) ? $userContext['user_id'] : null;
            $bug->user_role = (! empty($userContext['user_role'])) ? (string) $userContext['user_role'] : null;
            $bug->browser_data = DebugNotary::maskData($browserData);

            if (! empty($browserData['stack'])) {
                $bug->stack_trace = $browserData['stack'];
            }

            if ($logType === 'manual') {
                $bug->user_note = $data['note'] ?? null;
                $bug->tags = $data['tags'] ?? [];
            }

            $bug->updateTrendData();
            $bug->updateSeverity();
            $bug->save();

            if ($isNew) {
                // We use the Facade call to send notifications
                DebugNotary::notifyNewBug($bug);

                // Send to central
                $centralId = DebugNotary::sendToCentral([
                    'log_type' => $logType,
                    'message' => $message,
                    'severity' => $severity,
                    'file' => $file,
                    'line' => $line,
                    'stack_trace' => $browserData['stack'] ?? null,
                    'url' => $bug->url,
                    'screenshot' => $data['screenshot'] ?? null,
                    'attachment' => $data['attachment'] ?? null,
                    'attachment_name' => $data['attachment_name'] ?? null,
                    'browser_data' => $bug->browser_data,
                    'user_context' => $userContext,
                    'note' => $data['note'] ?? null,
                    'tags' => $data['tags'] ?? [],
                ]);

                if ($centralId) {
                    $bug->central_id = $centralId;
                    $bug->save();
                }
            }

            return response()->json(['success' => true]);
        }

        $request->validate([
            'screenshot' => ['nullable', 'max:10000000'], // Can be both string (base64) or file
            'note' => ['nullable', 'string'],
            'url' => ['nullable', 'string'],
        ]);

        if ($request->hasFile('screenshot')) {
            $request->validate([
                'screenshot' => ['image', 'mimes:jpeg,png,jpg,gif', 'max:5120'],
            ]);
        }

        $note = $request->input('note');
        $tags = array_map('trim', explode(',', $request->input('tags', '')));
        $tags = array_filter($tags);
        $url = $request->input('url');
        $browserData = $request->input('browser_data');
        if (is_string($browserData)) {
            $browserData = json_decode($browserData, true);
        }

        $userContext = DebugNotary::resolveUserContext();
        $message = __('debug-notary::messages.manual_log', ['note' => $note]);

        if (BugMuteRule::matches($message, 'browser', 0, $userContext)) {
            return response()->json(['success' => true]);
        }

        $screenshotPath = null;
        $screenshotBase64 = null;
        $storageMode = config('debug-notary.screenshot_storage', 'base64');

        if ($request->hasFile('screenshot')) {
            $file = $request->file('screenshot');
            $imageName = 'notary_'.time().'_'.Str::random(10).'.'.$file->getClientOriginalExtension();
            $screenshotPath = 'debug-notary/'.$imageName;

            Storage::disk('public')->put($screenshotPath, file_get_contents($file));

            if ($storageMode === 'base64' || $storageMode === 'both') {
                $screenshotBase64 = 'data:image/'.$file->getClientOriginalExtension().';base64,'.base64_encode(file_get_contents($file));
            }
        } elseif ($request->filled('screenshot')) {
            $screenshotData = $request->input('screenshot');

            if (Str::startsWith($screenshotData, 'data:image')) {
                if ($storageMode === 'base64' || $storageMode === 'both') {
                    $screenshotBase64 = $screenshotData;
                }

                if ($storageMode === 'file' || $storageMode === 'both') {
                    $extension = explode('/', explode(':', substr($screenshotData, 0, Str::position($screenshotData, ';')))[1])[1];
                    $image = str_replace('data:image/'.$extension.';base64,', '', $screenshotData);
                    $image = str_replace(' ', '+', $image);
                    $imageName = 'notary_'.time().'_'.Str::random(10).'.'.$extension;
                    $screenshotPath = 'debug-notary/'.$imageName;

                    Storage::disk('public')->put($screenshotPath, base64_decode($image));
                }
            }
        }

        $userId = (! empty($userContext['user_id'])) ? $userContext['user_id'] : null;
        $userRole = (! empty($userContext['user_role'])) ? (string) $userContext['user_role'] : null;

        $bug = RecordedBug::create([
            'log_type' => 'notary',
            'message' => $message,
            'user_note' => $note,
            'tags' => $tags,
            'url' => $url,
            'browser_data' => DebugNotary::maskData($browserData ?? []),
            'screenshot' => $screenshotBase64,
            'screenshot_path' => $screenshotPath,
            'severity' => 'info',
            'file' => 'browser',
            'line' => 0,
            'last_seen_at' => now(),
            'user_id' => $userId,
            'user_role' => $userRole,
        ]);

        $bug->updateTrendData();
        $bug->save();

        $attachmentBase64 = null;
        $attachmentName = null;

        if ($request->hasFile('attachment')) {
            $attachment = $request->file('attachment');
            $attachmentOriginalName = $attachment->getClientOriginalName();
            $attachmentNameStore = 'attachment_'.time().'_'.Str::random(10).'.'.$attachment->getClientOriginalExtension();
            $attachmentPath = 'debug-notary/attachments/'.$attachmentNameStore;

            $attachmentContent = file_get_contents($attachment);
            Storage::disk('local')->put($attachmentPath, $attachmentContent);

            $attachmentBase64 = base64_encode($attachmentContent);
            $attachmentName = $attachmentOriginalName;

            $bug->messages()->create([
                'user_id' => $userId,
                'message' => __('debug-notary::messages.attachment_added', ['name' => $attachmentOriginalName]),
                'attachment_path' => $attachmentPath,
                'attachment_type' => $attachment->getClientMimeType(),
            ]);
        }

        // Send to central
        $centralId = DebugNotary::sendToCentral([
            'log_type' => 'manual',
            'message' => $bug->message,
            'severity' => $bug->severity,
            'file' => $bug->file,
            'line' => $bug->line,
            'url' => $bug->url,
            'screenshot' => $bug->screenshot,
            'attachment' => $attachmentBase64,
            'attachment_name' => $attachmentName,
            'browser_data' => $bug->browser_data,
            'user_context' => $userContext,
            'note' => $note,
            'tags' => $tags,
        ]);

        if ($centralId) {
            $bug->central_id = $centralId;
            $bug->save();
        }

        return response()->json(['success' => true]);
    }

    public function updateStatus(Request $request, $id)
    {
        $this->authorizeDebugNotaryAccess();

        $request->validate([
            'status' => 'required|string|in:open,in_progress,pending,resolved,wont_fix',
        ]);

        $bug = RecordedBug::findOrFail($id);
        $oldStatus = $bug->status;
        $newStatusVal = $request->input('status');

        if ($bug->status->value !== $newStatusVal) {
            $bug->update(['status' => $newStatusVal]);
            $bug->refresh();
            $newStatus = $bug->status;

            DebugNotary::syncBugUpdateToCentral($bug);

            $bug->messages()->create([
                'user_id' => auth()->id(),
                'message' => __('debug-notary::messages.history_status_changed', [
                    'old' => $oldStatus->label(),
                    'new' => $newStatus->label(),
                    'user' => auth()->user()?->name ?? 'System',
                ]),
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('message', __('debug-notary::messages.status_updated'));
    }

    public function updateAssignee(Request $request, $id)
    {
        $this->authorizeDebugNotaryAccess();

        $userId = $request->input('assigned_to_id') ?: null;
        $bug = RecordedBug::findOrFail($id);

        if ($bug->assigned_to_id != $userId) {
            $bug->update(['assigned_to_id' => $userId]);
            $bug->load('assignedTo');

            DebugNotary::syncBugUpdateToCentral($bug);

            $assigneeName = $bug->assignedTo?->name ?? __('debug-notary::messages.nobody');

            $bug->messages()->create([
                'user_id' => auth()->id(),
                'message' => __('debug-notary::messages.history_assignee_changed', [
                    'name' => $assigneeName,
                    'user' => auth()->user()?->name ?? 'System',
                ]),
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('message', __('debug-notary::messages.status_updated'));
    }

    public function updateEstimate(Request $request, $id)
    {
        $this->authorizeDebugNotaryAccess();

        $bug = RecordedBug::findOrFail($id);

        if ($bug->isEstimateAccepted()) {
            if ($request->wantsJson()) {
                return response()->json(['error' => __('debug-notary::messages.estimate_locked_error')], 422);
            }

            return redirect()->back()->with('error', __('debug-notary::messages.estimate_locked_error'));
        }

        $request->validate([
            'estimate_hours' => 'nullable|integer|min:0',
            'estimate_minutes' => 'nullable|integer|min:0|max:59',
        ]);

        $hours = $request->input('estimate_hours') !== null && $request->input('estimate_hours') !== '' ? (int) $request->input('estimate_hours') : null;
        $minutes = $request->input('estimate_minutes') !== null && $request->input('estimate_minutes') !== '' ? (int) $request->input('estimate_minutes') : null;

        if ($hours === 0 && $minutes === 0) {
            $hours = null;
            $minutes = null;
        }

        $bug->update([
            'estimate_hours' => $hours,
            'estimate_minutes' => $minutes,
        ]);

        $bug->refresh();
        DebugNotary::syncBugUpdateToCentral($bug);

        $userName = auth()->user()?->name ?? 'System';
        $formatted = $bug->formattedEstimate();

        if ($formatted) {
            $bug->messages()->create([
                'user_id' => auth()->id(),
                'message' => __('debug-notary::messages.history_estimate_set', [
                    'estimate' => $formatted,
                    'user' => $userName,
                ]),
            ]);
        } else {
            $bug->messages()->create([
                'user_id' => auth()->id(),
                'message' => __('debug-notary::messages.history_estimate_removed', [
                    'user' => $userName,
                ]),
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('message', __('debug-notary::messages.status_updated'));
    }

    public function acceptEstimate(Request $request, $id)
    {
        $this->authorizeDebugNotaryAccess();

        $bug = RecordedBug::findOrFail($id);

        if ($bug->isEstimateAccepted()) {
            if ($request->wantsJson()) {
                return response()->json(['error' => __('debug-notary::messages.estimate_accepted')], 422);
            }

            return redirect()->back()->with('error', __('debug-notary::messages.estimate_accepted'));
        }

        if ($bug->estimate_hours === null && $bug->estimate_minutes === null) {
            if ($request->wantsJson()) {
                return response()->json(['error' => __('debug-notary::messages.estimate_not_set')], 422);
            }

            return redirect()->back()->with('error', __('debug-notary::messages.estimate_not_set'));
        }

        $acceptedAt = now();
        $user = auth()->user();
        $userName = $user?->name ?? 'Ukendt';

        $bug->update([
            'estimate_accepted_at' => $acceptedAt,
            'estimate_accepted_by_id' => $user?->id,
            'estimate_accepted_by_name' => $userName,
        ]);

        $bug->refresh();
        DebugNotary::syncBugUpdateToCentral($bug);

        $formatted = $bug->formattedEstimate() ?: '0 timer 0 minutter';
        $dateStr = $acceptedAt->format('d/m/Y H:i');

        $bug->messages()->create([
            'user_id' => $user?->id,
            'message' => __('debug-notary::messages.history_estimate_accepted', [
                'estimate' => $formatted,
                'user' => $userName,
                'time' => $dateStr,
            ]),
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('message', __('debug-notary::messages.estimate_accepted'));
    }

    public function destroy($id)
    {
        $this->authorizeDebugNotaryAccess();

        RecordedBug::findOrFail($id)->delete();

        return redirect()->back()->with('message', __('debug-notary::messages.bug_deleted'));
    }

    public function bulkDestroy(Request $request)
    {
        $this->authorizeDebugNotaryAccess();

        if ($request->boolean('delete_all')) {
            $search = $request->input('search');
            $tag = $request->input('tag');

            $query = RecordedBug::query()
                ->when($search, function ($query) use ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('message', 'like', '%'.$search.'%')
                            ->orWhere('file', 'like', '%'.$search.'%')
                            ->orWhere('user_note', 'like', '%'.$search.'%');
                    });
                })
                ->when($tag, function ($query) use ($tag) {
                    $query->whereJsonContains('tags', $tag);
                });

            $count = $query->count();
            $query->delete();

            return redirect()->back()->with('message', __('debug-notary::messages.bugs_deleted', ['count' => $count]));
        }

        $ids = $request->input('ids', []);

        if (empty($ids)) {
            return redirect()->back()->with('message', __('debug-notary::messages.no_bugs_selected'));
        }

        RecordedBug::whereIn('id', $ids)->delete();

        return redirect()->back()->with('message', __('debug-notary::messages.bugs_deleted', ['count' => count($ids)]));
    }

    protected function authorizeSyncRequest(Request $request): void
    {
        $configuredKey = config('debug-notary.api_key') ?: config('debug-notary.central.api_key');

        $token = $request->bearerToken()
            ?? $request->header('X-Notary-Token')
            ?? $request->header('X-Api-Key');

        if (empty($configuredKey) || ! $token || ! hash_equals((string) $configuredKey, (string) $token)) {
            abort(response()->json(['message' => 'Unauthorized'], 401));
        }
    }

    public function getSyncUsers(Request $request)
    {
        $this->authorizeSyncRequest($request);

        $users = DebugNotary::resolveUsersForSync();

        return response()->json([
            'users' => $users,
        ]);
    }

    public function receiveSyncMessage(Request $request)
    {
        $this->authorizeSyncRequest($request);

        $data = $request->validate([
            'central_id' => 'required|integer',
            'message' => 'nullable|string',
            'user_name' => 'nullable|string',
            'attachment_path' => 'nullable|string',
            'attachment_type' => 'nullable|string',
            'attachment_name' => 'nullable|string',
            'attachment_data' => 'nullable|string',
            'attachment_base64' => 'nullable|string',
            'attachment' => 'nullable',
            'file' => 'nullable|file',
        ]);

        $bug = RecordedBug::where('central_id', $data['central_id'])->firstOrFail();

        $userName = $data['user_name'] ?? null;
        $attachmentPath = null;
        $attachmentType = $data['attachment_type'] ?? null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = $file->store('debug-notary/attachments', 'local');
            $attachmentType = $attachmentType ?: ($file->getClientOriginalExtension() ?: pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        } elseif ($request->hasFile('file')) {
            $file = $request->file('file');
            $attachmentPath = $file->store('debug-notary/attachments', 'local');
            $attachmentType = $attachmentType ?: ($file->getClientOriginalExtension() ?: pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        } elseif (! empty($data['attachment_data']) || ! empty($data['attachment_base64']) || (isset($data['attachment']) && is_string($data['attachment']) && ! empty($data['attachment']))) {
            $rawBase64 = $data['attachment_data'] ?? $data['attachment_base64'] ?? $data['attachment'];

            if (str_contains($rawBase64, 'base64,')) {
                $rawBase64 = explode('base64,', $rawBase64)[1];
            }

            $decoded = base64_decode($rawBase64, true);
            if ($decoded !== false) {
                $ext = $attachmentType;
                if (! $ext && ! empty($data['attachment_name'])) {
                    $ext = pathinfo($data['attachment_name'], PATHINFO_EXTENSION);
                }
                if (! $ext && ! empty($data['attachment_path'])) {
                    $ext = pathinfo($data['attachment_path'], PATHINFO_EXTENSION);
                }
                $ext = $ext ? strtolower($ext) : 'bin';

                $filename = 'debug-notary/attachments/'.Str::random(40).'.'.$ext;
                Storage::disk('local')->put($filename, $decoded);
                $attachmentPath = $filename;
                $attachmentType = $ext;
            }
        } elseif (! empty($data['attachment_path'])) {
            $attachmentPath = $data['attachment_path'];
            $attachmentType = $attachmentType ?: pathinfo($attachmentPath, PATHINFO_EXTENSION);
        }

        $bug->messages()->create([
            'user_id' => null, // Fra central
            'message' => ($userName ? $userName.': ' : '').($data['message'] ?? ''),
            'attachment_path' => $attachmentPath,
            'attachment_type' => $attachmentType,
        ]);

        return response()->json(['success' => true]);
    }

    public function messageAttachment(Request $request, $bugId, $messageId)
    {
        $this->authorizeDebugNotaryAccess();

        $bug = RecordedBug::findOrFail($bugId);
        $message = $bug->messages()->findOrFail($messageId);

        if (! $message->attachment_path) {
            abort(404, 'Attachment not found');
        }

        $disk = Storage::disk('local')->exists($message->attachment_path)
            ? 'local'
            : (Storage::disk('public')->exists($message->attachment_path) ? 'public' : null);

        if (! $disk) {
            abort(404, 'Attachment file not found');
        }

        if ($request->boolean('download')) {
            return Storage::disk($disk)->download($message->attachment_path, basename($message->attachment_path));
        }

        return Storage::disk($disk)->response($message->attachment_path);
    }

    public function receiveSyncBug(Request $request)
    {
        $this->authorizeSyncRequest($request);

        $data = $request->validate([
            'central_id' => 'required|integer',
            'status' => 'nullable|string',
            'assigned_to_email' => 'nullable|string',
            'assigned_to_name' => 'nullable|string',
            'assigned_to_type' => 'nullable|string',
            'external_user_id' => 'nullable|string',
            'user_name' => 'nullable|string',
            'external_user_name' => 'nullable|string',
            'estimate_hours' => 'nullable|integer|min:0',
            'estimate_minutes' => 'nullable|integer|min:0|max:59',
            'estimate_accepted' => 'nullable|boolean',
            'estimate_accepted_at' => 'nullable|date',
            'estimate_accepted_by_name' => 'nullable|string',
            'estimate_accepted_by_email' => 'nullable|string',
        ]);

        $bug = RecordedBug::where('central_id', $data['central_id'])->firstOrFail();

        $actorName = $data['external_user_name'] ?? $data['user_name'] ?? $data['assigned_to_name'] ?? 'DebugCentral';

        if (isset($data['status'])) {
            $currentStatusVal = $bug->status instanceof \UnitEnum ? $bug->status->value : $bug->status;
            if ($currentStatusVal !== $data['status']) {
                $statusLabels = [
                    'open' => 'Åben',
                    'in_progress' => 'I gang',
                    'pending' => 'Venter',
                    'resolved' => 'Løst',
                    'wont_fix' => 'Løses ikke',
                ];
                $statusLabel = $statusLabels[$data['status']] ?? $data['status'];
                $bug->status = $data['status'];
                $bug->messages()->create([
                    'user_id' => null,
                    'message' => "Status ændret til '{$statusLabel}' af {$actorName}",
                ]);
            }
        }

        if (array_key_exists('assigned_to_email', $data)) {
            $oldAssigneeId = $bug->assigned_to_id;
            $newAssignee = null;
            if ($data['assigned_to_email']) {
                $userModel = config('debug-notary.user_model')
                    ?: config('auth.providers.users.model')
                        ?: User::class;

                if (! empty($data['external_user_id']) && class_exists($userModel)) {
                    $newAssignee = $userModel::find($data['external_user_id']);
                }
                if (! $newAssignee && ! empty($data['assigned_to_email']) && class_exists($userModel)) {
                    $newAssignee = $userModel::where('email', $data['assigned_to_email'])->first();
                }
                $bug->assigned_to_id = $newAssignee ? $newAssignee->id : null;
            } else {
                $bug->assigned_to_id = null;
            }

            if ($oldAssigneeId !== $bug->assigned_to_id) {
                $assigneeName = $newAssignee?->name ?? $data['assigned_to_name'] ?? null;
                if ($assigneeName) {
                    $bug->messages()->create([
                        'user_id' => null,
                        'message' => "Tildelt til {$assigneeName} af {$actorName}",
                    ]);
                } else {
                    $bug->messages()->create([
                        'user_id' => null,
                        'message' => "Tildeling fjernet af {$actorName}",
                    ]);
                }
            }
        }

        // Handle estimate hours and minutes if estimate is not yet accepted (acceptance is binding)
        if ((array_key_exists('estimate_hours', $data) || array_key_exists('estimate_minutes', $data)) && ! $bug->isEstimateAccepted()) {
            $newHours = array_key_exists('estimate_hours', $data) ? ($data['estimate_hours'] !== null && $data['estimate_hours'] !== '' ? (int) $data['estimate_hours'] : null) : $bug->estimate_hours;
            $newMinutes = array_key_exists('estimate_minutes', $data) ? ($data['estimate_minutes'] !== null && $data['estimate_minutes'] !== '' ? (int) $data['estimate_minutes'] : null) : $bug->estimate_minutes;

            if ($newHours !== $bug->estimate_hours || $newMinutes !== $bug->estimate_minutes) {
                $bug->estimate_hours = $newHours;
                $bug->estimate_minutes = $newMinutes;

                $formatted = $bug->formattedEstimate();
                if ($formatted) {
                    $bug->messages()->create([
                        'user_id' => null,
                        'message' => "Estimat sat til {$formatted} af {$actorName}",
                    ]);
                } else {
                    $bug->messages()->create([
                        'user_id' => null,
                        'message' => "Estimat fjernet af {$actorName}",
                    ]);
                }
            }
        }

        // Handle estimate acceptance
        $estimateAccepted = isset($data['estimate_accepted']) ? filter_var($data['estimate_accepted'], FILTER_VALIDATE_BOOLEAN) : false;
        if (($estimateAccepted || ! empty($data['estimate_accepted_at'])) && ! $bug->isEstimateAccepted()) {
            $acceptedAt = ! empty($data['estimate_accepted_at']) ? Carbon::parse($data['estimate_accepted_at']) : now();
            $acceptedByName = $data['estimate_accepted_by_name'] ?? $actorName;

            $userModel = config('debug-notary.user_model')
                ?: config('auth.providers.users.model')
                    ?: User::class;

            $acceptedUser = null;
            if (! empty($data['external_user_id']) && class_exists($userModel)) {
                $acceptedUser = $userModel::find($data['external_user_id']);
            }
            if (! $acceptedUser && ! empty($data['estimate_accepted_by_email']) && class_exists($userModel)) {
                $acceptedUser = $userModel::where('email', $data['estimate_accepted_by_email'])->first();
            }

            $bug->estimate_accepted_at = $acceptedAt;
            $bug->estimate_accepted_by_id = $acceptedUser?->id;
            $bug->estimate_accepted_by_name = $acceptedByName;

            $formatted = $bug->formattedEstimate() ?: '0 timer 0 minutter';
            $dateStr = $acceptedAt->format('d/m/Y H:i');

            $bug->messages()->create([
                'user_id' => null,
                'message' => "Estimat ({$formatted}) godkendt bindende af {$acceptedByName} ({$dateStr})",
            ]);
        }

        $bug->save();

        return response()->json(['success' => true]);
    }
}
