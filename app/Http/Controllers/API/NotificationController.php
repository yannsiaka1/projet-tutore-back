<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class NotificationController extends Controller
{

    /**
     * Récupérer la liste des notifications pour l'utilisateur connecté.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $notifications = Notification::where('user_id', $request->user()->id)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Notification $notification) => $this->presenter($notification));

        return response()->json($notifications);
    }

    /**
     * Marquer une notification comme lue.
     *
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function markAsRead(Request $request, $id)
    {
        $notification = Notification::where('user_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        $notification->update(['is_read' => true]);

        return response()->json(['message' => 'Notification marquée comme lue']);
    }

    /** Garde une trace, pour l'utilisateur connecté, d'une action qu'il vient de faire. */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), ['message' => 'required|string|max:255']);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $notification = Notification::create([
            'user_id' => $request->user()->id,
            'message' => $request->message,
            'date' => now()->toDateString(),
            'is_read' => false,
        ]);

        return response()->json($this->presenter($notification), 201);
    }

    private function presenter(Notification $notification): array
    {
        return [
            'id' => $notification->id,
            'message' => $notification->message,
            'date' => $notification->date->toDateString(),
            'is_read' => $notification->is_read,
        ];
    }
}
