<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('media.{userId}', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});

Broadcast::channel('chat.{conversationId}', function ($user, $conversationId) {
    $conversation = \App\Models\Conversation::find($conversationId);
    
    if (!$conversation) {
        return false;
    }

    // Use the robust access check from the User model (handles ownership + shared access)
    $hasAccess = $user->hasAccessToAccount($conversation->social_account_id);

    return $hasAccess || $user->role === 'admin';
});

// Presence channel for tracking online users in conversations
Broadcast::channel('chat.{conversationId}', function ($user, $conversationId) {
    $conversation = \App\Models\Conversation::find($conversationId);
    
    if (!$conversation) {
        return false;
    }

    $hasAccess = $user->hasAccessToAccount($conversation->social_account_id);

    if ($hasAccess || $user->role === 'admin') {
        return ['id' => $user->id, 'name' => $user->name];
    }
    
    return false;
});
