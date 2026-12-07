<?php

use App\Http\Controllers\ContactCentreController;
use App\Http\Controllers\CRM\FacebookLeadWebhookController;
use App\Http\Controllers\CRM\GoogleAdsLeadWebhookController;
use App\Http\Controllers\CRM\LinkedInLeadWebhookController;
use App\Http\Controllers\CRM\SnapchatLeadWebhookController;
use App\Http\Controllers\CRM\WhatsAppLeadWebhookController;
use App\Http\Controllers\CRM\LeadCaptureController;
use App\Http\Controllers\Support\TicketController;
use App\Http\Middleware\ActiveApiUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware(['auth:sanctum', ActiveApiUser::class, 'abilities:profile:read', 'throttle:60,1']);

Route::post('/v1/leads/capture/{organization:code}', [LeadCaptureController::class, 'website'])->middleware('throttle:crm-lead-capture')->name('api.leads.capture.website');
Route::get('/webhooks/facebook/leads', [FacebookLeadWebhookController::class, 'verify'])->name('api.webhooks.facebook.leads.verify');
Route::post('/webhooks/facebook/leads', [FacebookLeadWebhookController::class, 'receive'])->middleware('throttle:facebook-lead-webhook')->name('api.webhooks.facebook.leads.receive');
Route::post('/webhooks/google-ads/leads/{webhookId}', [GoogleAdsLeadWebhookController::class, 'receive'])->middleware('throttle:google-ads-webhook')->whereUuid('webhookId')->name('api.webhooks.google-ads.leads.receive');
Route::get('/webhooks/whatsapp/leads', [WhatsAppLeadWebhookController::class, 'verify'])->name('api.webhooks.whatsapp.leads.verify');
Route::post('/webhooks/whatsapp/leads', [WhatsAppLeadWebhookController::class, 'receive'])->middleware('throttle:whatsapp-lead-webhook')->name('api.webhooks.whatsapp.leads.receive');
Route::get('/webhooks/linkedin/leads/{webhookId}', [LinkedInLeadWebhookController::class, 'verify'])->whereUuid('webhookId')->name('api.webhooks.linkedin.leads.verify');
Route::post('/webhooks/linkedin/leads/{webhookId}', [LinkedInLeadWebhookController::class, 'receive'])->middleware('throttle:linkedin-lead-webhook')->whereUuid('webhookId')->name('api.webhooks.linkedin.leads.receive');
Route::post('/webhooks/snapchat/leads/{webhookId}', [SnapchatLeadWebhookController::class, 'receive'])->middleware('throttle:snapchat-lead-webhook')->whereUuid('webhookId')->name('api.webhooks.snapchat.leads.receive');
Route::middleware(['auth:sanctum', ActiveApiUser::class, 'abilities:leads:create'])->post('/v1/leads', [LeadCaptureController::class, 'api'])->middleware('throttle:30,1')->name('api.leads.store');
Route::middleware(['auth:sanctum', ActiveApiUser::class, 'abilities:tickets:create'])->post('/v1/tickets', [TicketController::class, 'apiCreate'])->middleware('throttle:30,1')->name('api.tickets.store');
Route::middleware(['auth:sanctum', ActiveApiUser::class, 'abilities:tickets:reply'])->post('/v1/tickets/{ticket}/replies', [TicketController::class, 'apiReply'])->middleware('throttle:30,1')->whereNumber('ticket')->name('api.tickets.replies.store');
Route::post('/v1/pbx/{connection}/events', [ContactCentreController::class, 'webhook'])->middleware('throttle:pbx-events')->name('api.pbx.events');
