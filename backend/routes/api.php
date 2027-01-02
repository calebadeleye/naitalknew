<?php

use App\Http\Controllers\Api\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Api\Admin\BillingSettingsController as AdminBillingSettingsController;
use App\Http\Controllers\Api\Admin\BlockedIpsController as AdminBlockedIpsController;
use App\Http\Controllers\Api\Admin\BlogPostController;
use App\Http\Controllers\Api\Admin\ChurnAnalyticsController;
use App\Http\Controllers\Api\Admin\ClientLifecycleController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\DnsZoneController;
use App\Http\Controllers\Api\Admin\DomainAssignmentController;
use App\Http\Controllers\Api\Admin\DomainController as AdminDomainController;
use App\Http\Controllers\Api\Admin\DomainPricingController;
use App\Http\Controllers\Api\Admin\DomainPricingSettingsController;
use App\Http\Controllers\Api\Admin\NaitalkCallTenantController;
use App\Http\Controllers\Api\Admin\FaqController;
use App\Http\Controllers\Api\Admin\FtpAccountController as AdminFtpAccountController;
use App\Http\Controllers\Api\Admin\HostingPlanController;
use App\Http\Controllers\Api\Admin\HostingServiceLifecycleController;
use App\Http\Controllers\Api\Admin\InvoiceController as AdminInvoiceController;
use App\Http\Controllers\Api\Admin\InvoicePaymentController as AdminInvoicePaymentController;
use App\Http\Controllers\Api\Admin\IspConfigLegacyImportController;
use App\Http\Controllers\Api\Admin\KnowledgeBaseController;
use App\Http\Controllers\Api\Admin\MailboxController as AdminMailboxController;
use App\Http\Controllers\Api\Admin\NaiGrowthController;
use App\Http\Controllers\Api\Admin\NaiGrowthEmailDraftController;
use App\Http\Controllers\Api\Admin\NaiGrowthSocialAccountController;
use App\Http\Controllers\Api\Admin\PageSeoMetadataController;
use App\Http\Controllers\Api\Admin\PaymentMethodsController as AdminPaymentMethodsController;
use App\Http\Controllers\Api\Admin\ProvisioningController;
use App\Http\Controllers\Api\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\Admin\RecordsController;
use App\Http\Controllers\Api\Admin\ServiceOfferingController as AdminServiceOfferingController;
use App\Http\Controllers\Api\Admin\ServicesDashboardController;
use App\Http\Controllers\Api\Admin\ServiceStatusController;
use App\Http\Controllers\Api\Admin\FreeSslSettingController;
use App\Http\Controllers\Api\Admin\SslCertificateController;
use App\Http\Controllers\Api\Admin\SupportTicketController as AdminSupportTicketController;
use App\Http\Controllers\Api\Admin\WebsiteQuoteController as AdminWebsiteQuoteController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\NaitalkCallSyncController;
use App\Http\Controllers\Api\Client\CartController;
use App\Http\Controllers\Api\Client\CheckoutController;
use App\Http\Controllers\Api\Client\ClientProfileController;
use App\Http\Controllers\Api\Client\DashboardController as ClientDashboardController;
use App\Http\Controllers\Api\Client\NaitalkCallController as ClientNaitalkCallController;
use App\Http\Controllers\Api\Client\DomainContactController;
use App\Http\Controllers\Api\Client\DomainController;
use App\Http\Controllers\Api\Client\DomainDnsController;
use App\Http\Controllers\Api\Client\DomainOrderController;
use App\Http\Controllers\Api\Client\DomainTransferController;
use App\Http\Controllers\Api\Client\HelpAssistantController;
use App\Http\Controllers\Api\Client\Hosting\DatabaseController;
use App\Http\Controllers\Api\Client\Hosting\EmailSetupController;
use App\Http\Controllers\Api\Client\Hosting\FileManagerController;
use App\Http\Controllers\Api\Client\Hosting\FtpAccountController;
use App\Http\Controllers\Api\Client\Hosting\HostingControlPanelController;
use App\Http\Controllers\Api\Client\Hosting\MailboxController;
use App\Http\Controllers\Api\Client\Hosting\SoftwareController;
use App\Http\Controllers\Api\Client\Hosting\WebsiteSettingsController;
use App\Http\Controllers\Api\Client\Hosting\WebsiteStatisticsController;
use App\Http\Controllers\Api\Client\InvoiceController;
use App\Http\Controllers\Api\Client\InvoicePaymentController;
use App\Http\Controllers\Api\Client\OrderController;
use App\Http\Controllers\Api\Client\PaymentOptionsController;
use App\Http\Controllers\Api\Client\SavedCardPaymentController;
use App\Http\Controllers\Api\Client\SavedPaymentMethodController;
use App\Http\Controllers\Api\Client\ServiceCatalogController;
use App\Http\Controllers\Api\Client\ServiceOrderController;
use App\Http\Controllers\Api\Client\ServicesController;
use App\Http\Controllers\Api\Client\SupportTicketController as ClientSupportTicketController;
use App\Http\Controllers\Api\Client\WalletController;
use App\Http\Controllers\Api\Client\WalletFundingController;
use App\Http\Controllers\Api\Client\WalletPaymentController;
use App\Http\Controllers\Api\Greenmail\AccountController as GreenmailAccountController;
use App\Http\Controllers\Api\Greenmail\AssistantController as GreenmailAssistantController;
use App\Http\Controllers\Api\Greenmail\AttachmentController as GreenmailAttachmentController;
use App\Http\Controllers\Api\Greenmail\CalendarController as GreenmailCalendarController;
use App\Http\Controllers\Api\Greenmail\DeletionRequestController as GreenmailDeletionRequestController;
use App\Http\Controllers\Api\Greenmail\ExpoPushController as GreenmailExpoPushController;
use App\Http\Controllers\Api\Greenmail\CampaignController as GreenmailCampaignController;
use App\Http\Controllers\Api\Greenmail\ContactController as GreenmailContactController;
use App\Http\Controllers\Api\Greenmail\FollowUpController as GreenmailFollowUpController;
use App\Http\Controllers\Api\Greenmail\MailController as GreenmailMailController;
use App\Http\Controllers\Api\Greenmail\NoteController as GreenmailNoteController;
use App\Http\Controllers\Api\Greenmail\PasswordResetController as GreenmailPasswordResetController;
use App\Http\Controllers\Api\Greenmail\PushController as GreenmailPushController;
use App\Http\Controllers\Api\Greenmail\RuleController as GreenmailRuleController;
use App\Http\Controllers\Api\Greenmail\ScheduledController as GreenmailScheduledController;
use App\Http\Controllers\Api\Greenmail\SessionController as GreenmailSessionController;
use App\Http\Controllers\Api\Greenmail\SettingsController as GreenmailSettingsController;
use App\Http\Controllers\Api\Greenmail\SharedFileController as GreenmailSharedFileController;
use App\Http\Controllers\Api\Greenmail\SnoozeController as GreenmailSnoozeController;
use App\Http\Controllers\Api\Greenmail\TaskController as GreenmailTaskController;
use App\Http\Controllers\Api\Greenmail\TemplateController as GreenmailTemplateController;
use App\Http\Controllers\Api\Greenmail\UnsubscribeController as GreenmailUnsubscribeController;
use App\Http\Controllers\Api\Greenmail\VacationController as GreenmailVacationController;
use App\Http\Controllers\Api\Public\CatalogController;
use App\Http\Controllers\Api\Public\NaitalkCallController;
use App\Http\Controllers\Api\Public\ContentController;
use App\Http\Controllers\Api\Public\DomainSearchController;
use App\Http\Controllers\Api\Public\GreenmailStatsController;
use App\Http\Controllers\Api\Public\PaymentGatewayController;
use App\Http\Controllers\Api\Public\TrackingController;
use App\Http\Controllers\Api\Public\WebsiteQuoteController as PublicWebsiteQuoteController;
use App\Http\Middleware\EnsureDnsEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::get('/auth/turnstile', fn () => response()->json(['site_key' => \App\Services\Turnstile::enabled() ? config('services.turnstile.site_key') : null]));
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // NAI TALK sign-in: machine endpoints (stateless) and the main admin as its first client.
    Route::prefix('sso')->group(function (): void {
        Route::get('/.well-known/openid-configuration', [\App\Http\Controllers\Sso\OidcController::class, 'discovery']);
        Route::get('/jwks', [\App\Http\Controllers\Sso\OidcController::class, 'jwks']);
        Route::post('/token', [\App\Http\Controllers\Sso\OidcController::class, 'token'])->middleware('throttle:sso-token');
    });
    Route::get('/auth/sso/config', [\App\Http\Controllers\Api\AdminSsoController::class, 'config']);
    Route::post('/auth/sso', [\App\Http\Controllers\Api\AdminSsoController::class, 'signIn'])->middleware('throttle:sso-token');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);

    // Greenmail (webmail for hosted mailboxes). Signed in with the mailbox's own
    // email + password; requests then carry X-Greenmail-Token.
    Route::prefix('greenmail')->group(function (): void {
        Route::post('/session', [GreenmailSessionController::class, 'store'])->middleware('throttle:greenmail-login');
        Route::get('/signature-images/{owner}/{name}', [GreenmailSettingsController::class, 'signatureImage']);
        Route::get('/unsubscribe/{token}', [GreenmailUnsubscribeController::class, 'show'])->middleware('throttle:30,1');
        // Campaign reports: the open picture and tracked links (public, in the emails).
        Route::get('/t/o/{token}.gif', [\App\Http\Controllers\Api\Greenmail\CampaignTrackingController::class, 'open'])->where('token', '[0-9]+\.[0-9a-f]{24}')->middleware('throttle:120,1');
        Route::get('/t/c/{token}/{link}', [\App\Http\Controllers\Api\Greenmail\CampaignTrackingController::class, 'click'])->where(['token' => '[0-9]+\.[0-9a-f]{24}', 'link' => '[0-9]+'])->middleware('throttle:120,1');
        Route::get('/push/key', [GreenmailPushController::class, 'key']);
        Route::post('/password/forgot', [GreenmailPasswordResetController::class, 'forgot'])->middleware('throttle:greenmail-recovery');
        Route::post('/password/reset', [GreenmailPasswordResetController::class, 'reset'])->middleware('throttle:greenmail-recovery');
        Route::post('/unsubscribe/{token}', [GreenmailUnsubscribeController::class, 'store'])->middleware('throttle:30,1');
        // Sign-up forms on customers' own websites (public; docs/greenmail-signup-forms.md).
        Route::post('/forms/{key}/subscribe', [\App\Http\Controllers\Api\Greenmail\SubscribeController::class, 'subscribe'])->where('key', 'gmf_[a-z0-9]{24}')->middleware('throttle:greenmail-subscribe');
        Route::get('/forms/{key}/confirm/{token}', [\App\Http\Controllers\Api\Greenmail\SubscribeController::class, 'showConfirm'])->middleware('throttle:30,1');
        Route::post('/forms/{key}/confirm/{token}', [\App\Http\Controllers\Api\Greenmail\SubscribeController::class, 'confirm'])->middleware('throttle:30,1');
        Route::get('/forms/{key}/unsubscribe/{token}', [\App\Http\Controllers\Api\Greenmail\SubscribeController::class, 'showUnsubscribe'])->middleware('throttle:30,1');
        Route::post('/forms/{key}/unsubscribe/{token}', [\App\Http\Controllers\Api\Greenmail\SubscribeController::class, 'unsubscribe'])->middleware('throttle:30,1');
        Route::get('/shared/{token}', GreenmailSharedFileController::class)->middleware('throttle:60,1');

        // NAI TALK sign-in: opens only mailboxes the person linked while signed in with the mailbox password.
        Route::get('/sso/config', [\App\Http\Controllers\Api\Greenmail\SsoController::class, 'config']);
        Route::post('/sso/session', [\App\Http\Controllers\Api\Greenmail\SsoController::class, 'signIn'])->middleware('throttle:sso-token');

        Route::middleware('greenmail')->group(function (): void {
            Route::post('/sso/link', [\App\Http\Controllers\Api\Greenmail\SsoController::class, 'link'])->middleware('throttle:sso-token');
            Route::post('/sso/unlink', [\App\Http\Controllers\Api\Greenmail\SsoController::class, 'unlink']);
            Route::get('/session', [GreenmailSessionController::class, 'show']);
            Route::delete('/session', [GreenmailSessionController::class, 'destroy']);
            Route::put('/settings', [GreenmailSettingsController::class, 'update']);
            Route::post('/settings/signature-image', [GreenmailSettingsController::class, 'uploadSignatureImage'])->middleware('throttle:hosting-resource-create');
            Route::post('/folders/empty', [GreenmailMailController::class, 'emptyFolder']);
            Route::post('/messages/bulk', [GreenmailMailController::class, 'bulk']);
            Route::get('/folders', [GreenmailMailController::class, 'folders']);
            Route::get('/messages', [GreenmailMailController::class, 'index']);
            Route::get('/messages/locate', [GreenmailMailController::class, 'locate']);
            Route::get('/messages/{uid}', [GreenmailMailController::class, 'show'])->whereNumber('uid');
            Route::get('/messages/{uid}/attachments/{index}', [GreenmailMailController::class, 'attachment'])->whereNumber(['uid', 'index']);
            Route::patch('/messages/{uid}', [GreenmailMailController::class, 'update'])->whereNumber('uid');
            Route::post('/messages/{uid}/move', [GreenmailMailController::class, 'move'])->whereNumber('uid');
            Route::delete('/messages/{uid}', [GreenmailMailController::class, 'destroy'])->whereNumber('uid');
            Route::post('/send', [GreenmailMailController::class, 'send'])->middleware('throttle:greenmail-send');
            Route::post('/drafts', [GreenmailMailController::class, 'saveDraft']);
            Route::get('/contacts', [GreenmailContactController::class, 'index']);
            Route::post('/contacts', [GreenmailContactController::class, 'store']);
            Route::put('/contacts/{contact}', [GreenmailContactController::class, 'update']);
            Route::delete('/contacts/{contact}', [GreenmailContactController::class, 'destroy']);
            Route::post('/contacts/read-file', [GreenmailContactController::class, 'readFile'])->middleware('throttle:20,1');
            Route::post('/contacts/import', [GreenmailContactController::class, 'import'])->middleware('throttle:20,1');
            Route::post('/contact-groups', [GreenmailContactController::class, 'storeGroup']);
            Route::put('/contact-groups/{group}', [GreenmailContactController::class, 'updateGroup']);
            Route::delete('/contact-groups/{group}', [GreenmailContactController::class, 'destroyGroup']);
            Route::get('/signup-forms', [\App\Http\Controllers\Api\Greenmail\SignupFormController::class, 'index']);
            Route::post('/signup-forms', [\App\Http\Controllers\Api\Greenmail\SignupFormController::class, 'store'])->middleware('throttle:greenmail-settings');
            Route::put('/signup-forms/{form}', [\App\Http\Controllers\Api\Greenmail\SignupFormController::class, 'update'])->middleware('throttle:greenmail-settings');
            Route::get('/signup-forms/{form}/subscribers', [\App\Http\Controllers\Api\Greenmail\SignupFormController::class, 'subscribers']);
            Route::post('/signup-forms/{form}/secret', [\App\Http\Controllers\Api\Greenmail\SignupFormController::class, 'rotateSecret'])->middleware('throttle:greenmail-settings');
            Route::delete('/signup-forms/{form}', [\App\Http\Controllers\Api\Greenmail\SignupFormController::class, 'destroy']);
            Route::post('/assistant', GreenmailAssistantController::class)->middleware('throttle:greenmail-assistant');
            Route::get('/events', [GreenmailCalendarController::class, 'index']);
            Route::post('/events', [GreenmailCalendarController::class, 'store']);
            Route::put('/events/{event}', [GreenmailCalendarController::class, 'update']);
            Route::delete('/events/{event}', [GreenmailCalendarController::class, 'destroy']);
            Route::get('/tasks', [GreenmailTaskController::class, 'index']);
            Route::post('/tasks', [GreenmailTaskController::class, 'store']);
            Route::patch('/tasks/{task}', [GreenmailTaskController::class, 'update']);
            Route::delete('/tasks/{task}', [GreenmailTaskController::class, 'destroy']);
            Route::get('/check', [GreenmailMailController::class, 'check']);
            Route::get('/push', [GreenmailPushController::class, 'status']);
            Route::post('/push', [GreenmailPushController::class, 'store'])->middleware('throttle:greenmail-settings');
            Route::delete('/push', [GreenmailPushController::class, 'destroy']);
            Route::post('/push/test', [GreenmailPushController::class, 'test'])->middleware('throttle:greenmail-settings');
            Route::post('/push/problem', [GreenmailPushController::class, 'problem'])->middleware('throttle:greenmail-settings');
            // The phone app (Expo push tokens).
            Route::post('/push/expo', [GreenmailExpoPushController::class, 'store'])->middleware('throttle:greenmail-settings');
            Route::delete('/push/expo', [GreenmailExpoPushController::class, 'destroy']);
            Route::post('/push/expo/test', [GreenmailExpoPushController::class, 'test'])->middleware('throttle:greenmail-settings');
            Route::post('/password', [GreenmailAccountController::class, 'changePassword'])->middleware('throttle:greenmail-recovery');
            Route::post('/account/deletion-request', GreenmailDeletionRequestController::class)->middleware('throttle:greenmail-recovery');
            Route::put('/recovery-email', [GreenmailAccountController::class, 'setRecoveryEmail'])->middleware('throttle:greenmail-recovery');
            Route::post('/recovery-email/confirm', [GreenmailAccountController::class, 'confirmRecoveryEmail'])->middleware('throttle:greenmail-recovery');
            Route::post('/scheduled', [GreenmailMailController::class, 'schedule'])->middleware('throttle:greenmail-send');
            Route::get('/scheduled', [GreenmailScheduledController::class, 'index']);
            Route::get('/snoozes', [GreenmailSnoozeController::class, 'index']);
            Route::post('/snoozes', [GreenmailSnoozeController::class, 'store'])->middleware('throttle:greenmail-settings');
            Route::delete('/snoozes/{snooze}', [GreenmailSnoozeController::class, 'destroy']);
            Route::get('/followups', [GreenmailFollowUpController::class, 'index']);
            Route::post('/followups', [GreenmailFollowUpController::class, 'store'])->middleware('throttle:greenmail-settings');
            Route::patch('/followups/{followUp}', [GreenmailFollowUpController::class, 'update']);
            Route::delete('/followups/{followUp}', [GreenmailFollowUpController::class, 'destroy']);
            Route::get('/attachments', [GreenmailAttachmentController::class, 'index']);
            Route::post('/attachments/forget', [GreenmailAttachmentController::class, 'forget']);
            Route::post('/attachments/share', [GreenmailAttachmentController::class, 'share'])->middleware('throttle:greenmail-settings');
            Route::get('/attachments/shares', [GreenmailAttachmentController::class, 'shares']);
            Route::delete('/attachments/shares/{share}', [GreenmailAttachmentController::class, 'revoke']);
            Route::delete('/scheduled/{scheduled}', [GreenmailScheduledController::class, 'destroy']);
            Route::get('/notes', [GreenmailNoteController::class, 'index']);
            Route::post('/notes', [GreenmailNoteController::class, 'store']);
            Route::put('/notes/{note}', [GreenmailNoteController::class, 'update']);
            Route::delete('/notes/{note}', [GreenmailNoteController::class, 'destroy']);
            Route::get('/templates', [GreenmailTemplateController::class, 'index']);
            Route::post('/templates', [GreenmailTemplateController::class, 'store']);
            Route::put('/templates/{template}', [GreenmailTemplateController::class, 'update']);
            Route::delete('/templates/{template}', [GreenmailTemplateController::class, 'destroy']);
            Route::get('/rules', [GreenmailRuleController::class, 'index']);
            Route::post('/rules', [GreenmailRuleController::class, 'store'])->middleware('throttle:greenmail-settings');
            Route::put('/rules/{rule}', [GreenmailRuleController::class, 'update'])->middleware('throttle:greenmail-settings');
            Route::delete('/rules/{rule}', [GreenmailRuleController::class, 'destroy'])->middleware('throttle:greenmail-settings');
            Route::get('/vacation', [GreenmailVacationController::class, 'show']);
            Route::put('/vacation', [GreenmailVacationController::class, 'update'])->middleware('throttle:greenmail-settings');
            Route::get('/campaigns/quota', [\App\Http\Controllers\Api\Greenmail\CampaignCreditController::class, 'show']);
            Route::post('/campaigns/credits/checkout', [\App\Http\Controllers\Api\Greenmail\CampaignCreditController::class, 'checkout'])->middleware('throttle:10,1');
            Route::get('/campaigns', [GreenmailCampaignController::class, 'index']);
            Route::post('/campaigns', [GreenmailCampaignController::class, 'store']);
            Route::get('/campaigns/{campaign}', [GreenmailCampaignController::class, 'show']);
            Route::put('/campaigns/{campaign}', [GreenmailCampaignController::class, 'update']);
            Route::delete('/campaigns/{campaign}', [GreenmailCampaignController::class, 'destroy']);
            Route::post('/campaigns/{campaign}/send', [GreenmailCampaignController::class, 'send']);
            Route::post('/campaigns/{campaign}/test', [GreenmailCampaignController::class, 'test'])->middleware('throttle:greenmail-send');
            Route::post('/campaigns/{campaign}/cancel', [GreenmailCampaignController::class, 'cancel']);
            Route::post('/campaigns/{campaign}/retry', [GreenmailCampaignController::class, 'retry']);
        });
    });
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);

    Route::get('/public/hosting-plans', [CatalogController::class, 'hostingPlans']);
    Route::get('/public/service-offerings/{slug}', [CatalogController::class, 'serviceOffering']);
    Route::get('/public/greenmail/stats', GreenmailStatsController::class);
    Route::get('/public/hosting-add-ons', [CatalogController::class, 'addOns']);
    Route::get('/public/billing-config', [CatalogController::class, 'billingConfig']);
    Route::get('/public/domains/search', [DomainSearchController::class, 'search'])->middleware('throttle:60,1');
    Route::get('/public/domains/pricing', [DomainSearchController::class, 'pricing']);
    Route::get('/public/domains/pricing-table', [DomainSearchController::class, 'pricingTable']);
    Route::get('/public/naitalk-call/pricing', [NaitalkCallController::class, 'pricing']);

    // Root-run tools on the Naitalk Call server only (Bearer NAITALK_CALL_SYNC_TOKEN).
    Route::get('/internal/naitalk-call/config', [NaitalkCallSyncController::class, 'config'])->middleware('throttle:60,1');
    Route::post('/internal/naitalk-call/synced', [NaitalkCallSyncController::class, 'synced'])->middleware('throttle:60,1');
    Route::post('/internal/naitalk-call/adopt', [NaitalkCallSyncController::class, 'adopt'])->middleware('throttle:10,1');
    Route::post('/internal/naitalk-call/events', [NaitalkCallSyncController::class, 'events']);

    Route::get('/public/blog', [ContentController::class, 'blogIndex']);
    Route::get('/public/blog/{slug}', [ContentController::class, 'blogShow']);
    Route::get('/public/knowledge-base', [ContentController::class, 'knowledgeBaseIndex']);
    Route::get('/public/knowledge-base/{slug}', [ContentController::class, 'knowledgeBaseShow']);
    Route::get('/public/faqs', [ContentController::class, 'faqs']);
    Route::get('/public/service-status', [ContentController::class, 'serviceStatus']);
    Route::get('/public/seo-metadata', [ContentController::class, 'seoMetadata']);
    Route::get('/public/images/search', [ContentController::class, 'image'])->middleware('throttle:60,1');
    Route::post('/public/website-quote', [PublicWebsiteQuoteController::class, 'store'])->middleware('throttle:website-quote');
    Route::post('/public/contact', [\App\Http\Controllers\Api\Public\ContactMessageController::class, 'store'])->middleware('throttle:contact');

    Route::post('/public/track/pageview', [TrackingController::class, 'pageview'])->middleware('throttle:tracking');
    Route::post('/public/track/heartbeat', [TrackingController::class, 'heartbeat'])->middleware('throttle:tracking');
    Route::post('/public/track/event', [TrackingController::class, 'event'])->middleware('throttle:tracking');

    Route::get('/payments/paystack/callback', [PaymentGatewayController::class, 'paystackCallback']);
    Route::post('/payments/paystack/webhook', [PaymentGatewayController::class, 'paystackWebhook']);
    Route::get('/payments/flutterwave/callback', [PaymentGatewayController::class, 'flutterwaveCallback']);
    Route::post('/payments/flutterwave/webhook', [PaymentGatewayController::class, 'flutterwaveWebhook']);
    Route::get('/payments/stripe/callback', [PaymentGatewayController::class, 'stripeCallback']);
    Route::post('/payments/stripe/webhook', [PaymentGatewayController::class, 'stripeWebhook']);
    Route::get('/payments/paypal/callback', [PaymentGatewayController::class, 'paypalCallback']);
    Route::get('/payments/naipay/return', [PaymentGatewayController::class, 'naipayReturn']);
    Route::post('/payments/naipay/notify', [PaymentGatewayController::class, 'naipayNotify'])->middleware('throttle:120,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:verification-resend');
        Route::post('/auth/email/verify-code', [AuthController::class, 'verifyCode'])->middleware('throttle:verification-code');

        Route::middleware('role:client')->prefix('client')->group(function (): void {
            Route::get('/dashboard', ClientDashboardController::class);
            Route::get('/payment-options', PaymentOptionsController::class);
            Route::get('/support-tickets', [ClientSupportTicketController::class, 'index']);
            Route::post('/support-tickets', [ClientSupportTicketController::class, 'store'])->middleware('throttle:support-ticket');
            Route::get('/support-tickets/{ticket}', [ClientSupportTicketController::class, 'show']);
            Route::post('/support-tickets/{ticket}/replies', [ClientSupportTicketController::class, 'reply'])->middleware('throttle:support-ticket');
            Route::post('/support-tickets/{ticket}/close', [ClientSupportTicketController::class, 'close']);
            Route::get('/support-tickets/{ticket}/messages/{message}/attachments/{index}', [ClientSupportTicketController::class, 'attachment'])->whereNumber('index');
            Route::get('/services/catalog', ServiceCatalogController::class);
            Route::post('/cart/quote', [CartController::class, 'quote']);
            Route::get('/orders', [OrderController::class, 'index']);
            Route::get('/orders/{order:order_number}/invoice', [InvoiceController::class, 'show']);
            Route::get('/orders/{order:order_number}/invoice/download', [InvoiceController::class, 'downloadPdf']);
            Route::get('/invoices', [InvoiceController::class, 'index']);
            Route::get('/invoices/{invoice:invoice_number}', [InvoiceController::class, 'showByNumber']);
            Route::get('/invoices/{invoice:invoice_number}/download', [InvoiceController::class, 'downloadByNumberPdf']);
            Route::get('/invoices/{invoice:invoice_number}/receipt', [InvoiceController::class, 'downloadReceiptPdf']);
            Route::post('/help-assistant', HelpAssistantController::class)->middleware('throttle:20,1');
            Route::get('/services', [ServicesController::class, 'index']);
            Route::get('/wallet', [WalletController::class, 'show']);
            Route::get('/wallet/transactions', [WalletController::class, 'transactions']);
            Route::get('/payment-methods', [SavedPaymentMethodController::class, 'index']);
            Route::get('/profile', [ClientProfileController::class, 'show']);
            Route::get('/profile/activity', [ClientProfileController::class, 'activity']);
            Route::get('/domains', [DomainController::class, 'index']);
            Route::get('/domains/{domain}', [DomainController::class, 'show']);
            Route::get('/domains/transfers/eligibility', [DomainTransferController::class, 'eligibility']);
            Route::get('/dns/status', [DomainDnsController::class, 'status']);
            Route::middleware(EnsureDnsEnabled::class)->group(function (): void {
                Route::get('/domains/{domain}/dns', [DomainDnsController::class, 'show'])->whereNumber('domain');
                Route::get('/domains/{domain}/nameservers', [DomainDnsController::class, 'showNameservers'])->whereNumber('domain');
                Route::post('/domains/{domain}/dns/check-delegation', [DomainDnsController::class, 'checkDelegation'])->whereNumber('domain')->middleware('throttle:dns-write');
            });
            Route::get('/domain-contact', [DomainContactController::class, 'show']);
            Route::get('/naitalk-call', [ClientNaitalkCallController::class, 'index']);
            Route::get('/naitalk-call/{tenant}/report', [ClientNaitalkCallController::class, 'report']);
            Route::put('/domain-contact', [DomainContactController::class, 'update']);

            // Managing your own account (profile fields, security toggles,
            // password) is never gated behind email verification — only
            // actions that move money or provision real infrastructure are.
            Route::put('/profile', [ClientProfileController::class, 'update']);
            Route::put('/profile/communication-preferences', [ClientProfileController::class, 'updateCommunicationPreferences']);
            Route::put('/profile/security', [ClientProfileController::class, 'updateSecurity']);
            Route::post('/profile/change-password', [ClientProfileController::class, 'changePassword'])->middleware('throttle:hosting-password-reset');

            Route::middleware('verified')->group(function (): void {
                Route::post('/orders/hosting', [CheckoutController::class, 'store']);
                Route::post('/orders/service', [ServiceOrderController::class, 'store']);
                Route::post('/orders/cart', [CartController::class, 'checkout']);
                Route::post('/invoices/{invoice:invoice_number}/pay/paystack', [InvoicePaymentController::class, 'paystack']);
                Route::post('/invoices/{invoice:invoice_number}/pay/flutterwave', [InvoicePaymentController::class, 'flutterwave']);
                Route::post('/invoices/{invoice:invoice_number}/pay/stripe', [InvoicePaymentController::class, 'stripe']);
                Route::post('/invoices/{invoice:invoice_number}/pay/paypal', [InvoicePaymentController::class, 'paypal']);
                Route::post('/invoices/{invoice:invoice_number}/pay/naipay', [InvoicePaymentController::class, 'naipay']);
                Route::post('/invoices/{invoice:invoice_number}/pay/bank-transfer', [InvoicePaymentController::class, 'bankTransfer']);
                Route::post('/invoices/{invoice:invoice_number}/pay/bank-transfer/proof', [InvoicePaymentController::class, 'uploadBankTransferProof'])->middleware('throttle:hosting-resource-create');
                Route::post('/invoices/{invoice:invoice_number}/pay/wallet', [WalletPaymentController::class, 'pay']);
                Route::post('/invoices/{invoice:invoice_number}/pay/saved-card/{paymentMethod}', [SavedCardPaymentController::class, 'pay']);
                Route::post('/wallet/fund/paystack', [WalletFundingController::class, 'paystack']);
                Route::post('/wallet/fund/flutterwave', [WalletFundingController::class, 'flutterwave']);
                Route::patch('/payment-methods/{paymentMethod}', [SavedPaymentMethodController::class, 'update']);
                Route::delete('/payment-methods/{paymentMethod}', [SavedPaymentMethodController::class, 'destroy']);

                Route::post('/domains/orders', [DomainOrderController::class, 'store']);
                Route::post('/domains/transfers', [DomainTransferController::class, 'store']);
                Route::patch('/domains/{domain}/auto-renew', [DomainController::class, 'updateAutoRenew']);
                Route::post('/domains/{domain}/hosting', [DomainController::class, 'addHosting']);
                Route::post('/domains/{domain}/renew', [DomainController::class, 'renew']);

                Route::middleware([EnsureDnsEnabled::class, 'throttle:dns-write'])->group(function (): void {
                    Route::post('/domains/{domain}/dns', [DomainDnsController::class, 'enable'])->whereNumber('domain');
                    Route::post('/domains/{domain}/dns/records', [DomainDnsController::class, 'storeRecord'])->whereNumber('domain');
                    Route::put('/domains/{domain}/dns/records/{record}', [DomainDnsController::class, 'updateRecord'])->whereNumber('domain');
                    Route::delete('/domains/{domain}/dns/records/{record}', [DomainDnsController::class, 'destroyRecord'])->whereNumber('domain');
                    Route::put('/domains/{domain}/nameservers', [DomainDnsController::class, 'updateNameservers'])->whereNumber('domain')->middleware('throttle:dns-nameservers');
                });

                Route::prefix('services/{service}')->group(function (): void {
                    Route::get('/manage', [HostingControlPanelController::class, 'show']);
                    Route::post('/manage/refresh', [HostingControlPanelController::class, 'refresh'])->middleware('throttle:hosting-manual-sync');
                    Route::post('/manage/auto-renew', [HostingControlPanelController::class, 'updateAutoRenew']);

                    Route::get('/email-setup', [EmailSetupController::class, 'show'])->middleware('throttle:30,1');
                    Route::post('/email-setup/send', [EmailSetupController::class, 'send'])->middleware('throttle:3,10');

                    Route::get('/mailboxes', [MailboxController::class, 'index']);
                    Route::post('/mailboxes', [MailboxController::class, 'store'])->middleware('throttle:hosting-resource-create');
                    Route::put('/mailboxes/{mailbox}', [MailboxController::class, 'update']);
                    Route::post('/mailboxes/{mailbox}/change-password', [MailboxController::class, 'changePassword'])->middleware('throttle:hosting-password-reset');
                    Route::post('/mailboxes/{mailbox}/suspend', [MailboxController::class, 'suspend']);
                    Route::post('/mailboxes/{mailbox}/resume', [MailboxController::class, 'resume']);
                    Route::delete('/mailboxes/{mailbox}', [MailboxController::class, 'destroy']);

                    Route::get('/databases', [DatabaseController::class, 'index']);
                    Route::post('/databases', [DatabaseController::class, 'store'])->middleware('throttle:hosting-resource-create');
                    Route::post('/databases/{database}/reset-password', [DatabaseController::class, 'resetPassword'])->middleware('throttle:hosting-password-reset');
                    Route::delete('/databases/{database}', [DatabaseController::class, 'destroy']);

                    Route::get('/ftp-accounts', [FtpAccountController::class, 'index']);
                    Route::post('/ftp-accounts', [FtpAccountController::class, 'store'])->middleware('throttle:hosting-resource-create');
                    Route::post('/ftp-accounts/{ftpAccount}/reset-password', [FtpAccountController::class, 'resetPassword'])->middleware('throttle:hosting-password-reset');
                    Route::post('/ftp-accounts/{ftpAccount}/disable', [FtpAccountController::class, 'disable']);
                    Route::delete('/ftp-accounts/{ftpAccount}', [FtpAccountController::class, 'destroy']);

                    Route::get('/website', [WebsiteSettingsController::class, 'show']);
                    Route::put('/website/php', [WebsiteSettingsController::class, 'updatePhp'])->middleware('throttle:hosting-manual-sync');
                    Route::post('/website/ssl/free', [WebsiteSettingsController::class, 'enableFreeSsl'])->middleware('throttle:hosting-manual-sync');
                    Route::post('/website/ssl/custom', [WebsiteSettingsController::class, 'installCustomSsl'])->middleware('throttle:hosting-resource-create');
                    Route::delete('/website/ssl', [WebsiteSettingsController::class, 'disableSsl'])->middleware('throttle:hosting-manual-sync');
                    Route::put('/website/proxy', [WebsiteSettingsController::class, 'updateProxy'])->middleware('throttle:hosting-manual-sync');
                    Route::post('/website/proxy/repair', [WebsiteSettingsController::class, 'repairProxy'])->middleware('throttle:hosting-manual-sync');
                    Route::get('/statistics', [WebsiteStatisticsController::class, 'show']);
                    Route::post('/website/blocked-ips', [WebsiteSettingsController::class, 'blockIp'])->middleware('throttle:hosting-resource-create');
                    Route::delete('/website/blocked-ips', [WebsiteSettingsController::class, 'unblockIp'])->middleware('throttle:hosting-resource-create');

                    Route::get('/files', [FileManagerController::class, 'index']);
                    Route::post('/files/upload', [FileManagerController::class, 'upload'])->middleware('throttle:hosting-resource-create');
                    Route::post('/files/extract', [FileManagerController::class, 'extract'])->middleware('throttle:hosting-resource-create');
                    Route::post('/files/mkdir', [FileManagerController::class, 'makeDirectory'])->middleware('throttle:hosting-resource-create');
                    Route::delete('/files', [FileManagerController::class, 'destroy'])->middleware('throttle:hosting-resource-create');
                    Route::get('/files/download', [FileManagerController::class, 'download']);

                    Route::get('/software', [SoftwareController::class, 'index']);
                    Route::post('/software/install', [SoftwareController::class, 'store'])->middleware('throttle:hosting-resource-create');
                    Route::get('/software/{installation}', [SoftwareController::class, 'show']);
                });
            });
        });

        Route::middleware('role:super_admin,admin_staff')->prefix('admin')->group(function (): void {
            Route::get('/sso/audit', [\App\Http\Controllers\Api\AdminSsoController::class, 'audit'])->middleware('role:super_admin');
            Route::get('/dashboard', AdminDashboardController::class);
            Route::get('/billing/renewals-overview', [ChurnAnalyticsController::class, 'overview']);
            Route::get('/ssl-certificates', [SslCertificateController::class, 'index']);
            Route::post('/ssl-certificates/refresh', [SslCertificateController::class, 'refresh']);
            Route::get('/settings/free-ssl', [FreeSslSettingController::class, 'show']);
            Route::put('/settings/free-ssl', [FreeSslSettingController::class, 'update']);
            Route::get('/settings/billing', [AdminBillingSettingsController::class, 'show']);
            Route::put('/settings/billing', [AdminBillingSettingsController::class, 'update']);
            Route::get('/settings/payment-methods', [AdminPaymentMethodsController::class, 'show']);
            Route::put('/settings/payment-methods/{method}', [AdminPaymentMethodsController::class, 'update']);
            Route::get('/analytics/overview', [AdminAnalyticsController::class, 'overview']);
            Route::get('/analytics/funnel', [AdminAnalyticsController::class, 'funnels']);
            Route::get('/analytics/service-pages', [AdminAnalyticsController::class, 'servicePages']);
            Route::get('/naigrowth/messages', [NaiGrowthController::class, 'index']);
            Route::post('/naigrowth/chat', [NaiGrowthController::class, 'chat']);
            Route::delete('/naigrowth/messages', [NaiGrowthController::class, 'clear']);
            Route::get('/naigrowth/email-drafts', [NaiGrowthEmailDraftController::class, 'index']);
            Route::get('/naigrowth/sender', [NaiGrowthEmailDraftController::class, 'sender']);
            Route::put('/naigrowth/sender', [NaiGrowthEmailDraftController::class, 'updateSender']);
            Route::put('/naigrowth/email-drafts/{naiGrowthEmailDraft}', [NaiGrowthEmailDraftController::class, 'update']);
            Route::post('/naigrowth/email-drafts/{naiGrowthEmailDraft}/approve', [NaiGrowthEmailDraftController::class, 'approve']);
            Route::post('/naigrowth/email-drafts/{naiGrowthEmailDraft}/discard', [NaiGrowthEmailDraftController::class, 'discard']);
            Route::get('/naigrowth/social-accounts', [NaiGrowthSocialAccountController::class, 'index']);
            Route::post('/naigrowth/social-accounts/{naiGrowthSocialAccount}/connect', [NaiGrowthSocialAccountController::class, 'connect']);
            Route::post('/naigrowth/social-accounts/{naiGrowthSocialAccount}/disconnect', [NaiGrowthSocialAccountController::class, 'disconnect']);
            Route::get('/clients', [RecordsController::class, 'clients']);
            Route::get('/clients/{client}', [RecordsController::class, 'clientDetail']);
            Route::get('/products', [RecordsController::class, 'products']);
            Route::get('/pricing-packages', [HostingPlanController::class, 'index']);
            Route::post('/pricing-packages', [HostingPlanController::class, 'store']);
            Route::put('/pricing-packages/{hostingPlan}', [HostingPlanController::class, 'update']);
            Route::delete('/pricing-packages/{hostingPlan}', [HostingPlanController::class, 'destroy']);
            Route::get('/service-offerings', [AdminServiceOfferingController::class, 'index']);
            Route::post('/service-offerings', [AdminServiceOfferingController::class, 'store']);
            Route::put('/service-offerings/{serviceOffering}', [AdminServiceOfferingController::class, 'update']);
            Route::delete('/service-offerings/{serviceOffering}', [AdminServiceOfferingController::class, 'destroy']);
            Route::get('/orders', [RecordsController::class, 'orders']);
            Route::post('/orders/{order:order_number}/cancel', [AdminOrderController::class, 'cancel']);
            Route::get('/services', [RecordsController::class, 'services']);
            Route::get('/services/grouped', [ServicesDashboardController::class, 'grouped']);
            Route::get('/server-capacity', [ServicesDashboardController::class, 'capacity']);
            Route::get('/blocked-ips', [AdminBlockedIpsController::class, 'index']);
            Route::post('/blocked-ips', [AdminBlockedIpsController::class, 'store']);
            Route::delete('/blocked-ips', [AdminBlockedIpsController::class, 'destroy']);
            Route::get('/services/{service}', [RecordsController::class, 'serviceDetail']);
            Route::get('/invoices', [RecordsController::class, 'invoices']);
            Route::post('/invoices', [AdminInvoiceController::class, 'store']);
            Route::put('/invoices/{invoice:invoice_number}', [AdminInvoiceController::class, 'update']);
            Route::post('/invoices/{invoice:invoice_number}/mark-paid', [AdminInvoicePaymentController::class, 'markPaid']);
            Route::post('/invoices/{invoice:invoice_number}/reject-bank-transfer', [AdminInvoicePaymentController::class, 'rejectBankTransfer']);
            Route::get('/payments/{payment}/receipt', [AdminInvoicePaymentController::class, 'downloadReceipt']);
            Route::get('/payments', [RecordsController::class, 'payments']);
            Route::get('/support-tickets', [AdminSupportTicketController::class, 'index']);
            Route::get('/support-tickets/summary', [AdminSupportTicketController::class, 'needsReply']);
            Route::get('/support-tickets/{ticket}', [AdminSupportTicketController::class, 'show']);
            Route::post('/support-tickets/{ticket}/replies', [AdminSupportTicketController::class, 'reply']);
            Route::patch('/support-tickets/{ticket}', [AdminSupportTicketController::class, 'update']);
            Route::get('/support-tickets/{ticket}/messages/{message}/attachments/{index}', [AdminSupportTicketController::class, 'attachment'])->whereNumber('index');
            Route::get('/provisioning-logs', [RecordsController::class, 'provisioningLogs']);
            Route::get('/ispconfig-client-mappings', [RecordsController::class, 'ispConfigClientMappings']);
            Route::get('/audit-logs', [RecordsController::class, 'auditLogs']);
            Route::get('/website-quotes', [RecordsController::class, 'websiteQuotes']);
            Route::patch('/website-quotes/{websiteQuoteRequest}/status', [AdminWebsiteQuoteController::class, 'updateStatus']);

            Route::get('/blog-posts', [BlogPostController::class, 'index']);
            Route::post('/blog-posts', [BlogPostController::class, 'store']);
            Route::put('/blog-posts/{blogPost}', [BlogPostController::class, 'update']);
            Route::delete('/blog-posts/{blogPost}', [BlogPostController::class, 'destroy']);

            Route::get('/knowledge-base/groups', [KnowledgeBaseController::class, 'groups']);
            Route::post('/knowledge-base/groups', [KnowledgeBaseController::class, 'storeGroup']);
            Route::get('/knowledge-base/articles', [KnowledgeBaseController::class, 'articles']);
            Route::post('/knowledge-base/articles', [KnowledgeBaseController::class, 'storeArticle']);
            Route::put('/knowledge-base/articles/{article}', [KnowledgeBaseController::class, 'updateArticle']);
            Route::delete('/knowledge-base/articles/{article}', [KnowledgeBaseController::class, 'destroyArticle']);

            Route::get('/faqs', [FaqController::class, 'index']);
            Route::post('/faqs', [FaqController::class, 'store']);
            Route::put('/faqs/{faq}', [FaqController::class, 'update']);
            Route::delete('/faqs/{faq}', [FaqController::class, 'destroy']);

            Route::get('/service-statuses', [ServiceStatusController::class, 'index']);
            Route::put('/service-statuses/{serviceStatus}', [ServiceStatusController::class, 'update']);

            Route::get('/seo-metadata', [PageSeoMetadataController::class, 'index']);
            Route::put('/seo-metadata', [PageSeoMetadataController::class, 'upsert']);

            Route::post('/clients/{client}/convert-to-billing-client', [ClientLifecycleController::class, 'convertToBillingClient']);
            Route::post('/clients/{client}/sync-technical-record', [ClientLifecycleController::class, 'syncClient']);
            Route::post('/clients/{client}/impersonate', [ClientLifecycleController::class, 'impersonate']);
            Route::post('/clients/{client}/suspend', [ClientLifecycleController::class, 'suspend']);
            Route::post('/clients/{client}/deactivate', [ClientLifecycleController::class, 'deactivate']);
            Route::delete('/clients/{client}', [ClientLifecycleController::class, 'softDelete']);
            Route::post('/clients/{client}/restore', [ClientLifecycleController::class, 'restore']);
            Route::post('/ispconfig/import-legacy-client', [ClientLifecycleController::class, 'importLegacyClient']);
            Route::post('/ispconfig/legacy-import/preview', [IspConfigLegacyImportController::class, 'preview']);
            Route::post('/ispconfig/legacy-import/run', [IspConfigLegacyImportController::class, 'run']);
            Route::post('/legacy-services/{service}/override-renewal-date', [IspConfigLegacyImportController::class, 'overrideRenewalDate']);
            Route::post('/legacy-services/{service}/migrate', [IspConfigLegacyImportController::class, 'migrateToPackage']);
            Route::post('/legacy-services/{service}/notify-upgrade', [IspConfigLegacyImportController::class, 'notifyUpgrade']);
            Route::post('/legacy-services/{service}/generate-invoice', [IspConfigLegacyImportController::class, 'generateInvoice']);
            Route::post('/services/{service}/approve-provisioning', [ClientLifecycleController::class, 'approveProvisioning']);
            Route::post('/services/{service}/retry-provisioning', [ClientLifecycleController::class, 'retryProvisioning']);
            Route::post('/services/{service}/suspend', [HostingServiceLifecycleController::class, 'suspendService']);
            Route::post('/services/{service}/deactivate-website', [HostingServiceLifecycleController::class, 'deactivateWebsite']);
            Route::post('/services/{service}/reactivate-website', [HostingServiceLifecycleController::class, 'reactivateWebsite']);
            Route::delete('/services/{service}', [HostingServiceLifecycleController::class, 'deleteService']);
            Route::post('/services/{service}/schedule-deletion', [HostingServiceLifecycleController::class, 'scheduleAutoDeletion']);
            Route::post('/services/{service}/override-grace-period', [HostingServiceLifecycleController::class, 'overrideGracePeriod']);

            Route::get('/ispconfig/health', [ProvisioningController::class, 'health']);
            Route::post('/services/{service}/sync', [ProvisioningController::class, 'syncOne']);

            Route::post('/services/{service}/mailboxes/discover', [AdminMailboxController::class, 'discover']);
            Route::get('/services/{service}/ftp-accounts', [AdminFtpAccountController::class, 'index']);
            Route::post('/services/{service}/ftp-accounts', [AdminFtpAccountController::class, 'store']);
            Route::post('/services/{service}/ftp-accounts/{ftpAccount}/reset-password', [AdminFtpAccountController::class, 'resetPassword']);
            Route::post('/services/{service}/ftp-accounts/{ftpAccount}/disable', [AdminFtpAccountController::class, 'disable']);
            Route::delete('/services/{service}/ftp-accounts/{ftpAccount}', [AdminFtpAccountController::class, 'destroy']);
            Route::post('/ispconfig/sync-all', [ProvisioningController::class, 'syncAll']);
            Route::get('/hosting-usage-snapshots', [ProvisioningController::class, 'usageSnapshots']);
            Route::get('/mailbox-records', [ProvisioningController::class, 'mailboxRecords']);
            Route::get('/database-records', [ProvisioningController::class, 'databaseRecords']);
            Route::get('/ftp-account-records', [ProvisioningController::class, 'ftpAccountRecords']);

            Route::get('/domains', [RecordsController::class, 'domains']);
            Route::get('/domain-orders', [RecordsController::class, 'domainOrders']);
            Route::get('/domain-transfers', [RecordsController::class, 'domainTransfers']);
            Route::post('/domain-orders/{domainOrder}/mark-registered', [AdminDomainController::class, 'markRegistered']);
            Route::post('/domain-transfers/{transfer}/retry-sync', [AdminDomainController::class, 'retryTransferSync']);
            Route::post('/domains/{domain}/mark-source', [AdminDomainController::class, 'markSource']);
            Route::post('/domains/{domain}/link-hosting', [AdminDomainController::class, 'linkHosting']);
            Route::post('/domains/{domain}/unlink-hosting', [AdminDomainController::class, 'unlinkHosting']);
            Route::post('/domains/{domain}/send-dns-instructions', [AdminDomainController::class, 'sendDnsInstructions']);
            Route::post('/domains/{domain}/renew', [AdminDomainController::class, 'renew']);
            Route::post('/domains/{domain}/disable-auto-renew', [AdminDomainController::class, 'disableAutoRenew']);
            Route::post('/domains/{domain}/note', [AdminDomainController::class, 'addNote']);
            Route::get('/domains/{domain}/sync-logs', [AdminDomainController::class, 'syncLogs']);

            Route::middleware(EnsureDnsEnabled::class)->group(function (): void {
                Route::get('/dns/zones', [DnsZoneController::class, 'index']);
                Route::get('/dns/zones/{zone}', [DnsZoneController::class, 'show']);
                Route::post('/dns/zones/{zone}/check-delegation', [DnsZoneController::class, 'checkDelegation']);
            });

            Route::get('/domain-assignments', [DomainAssignmentController::class, 'index']);
            Route::post('/domain-assignments/{domain}/assign', [DomainAssignmentController::class, 'assign']);
            Route::post('/domain-assignments/{domain}/reassign', [DomainAssignmentController::class, 'reassign']);
            Route::post('/domain-assignments/{domain}/mark-internal', [DomainAssignmentController::class, 'markInternal']);
            Route::post('/domains/{domain}/refresh-from-cloudflare', [DomainAssignmentController::class, 'refreshFromCloudflare']);

            Route::get('/domain-pricing', [DomainPricingController::class, 'index']);
            Route::post('/domain-pricing', [DomainPricingController::class, 'store']);
            Route::post('/domain-pricing/sync', [DomainPricingController::class, 'sync']);
            Route::get('/domain-pricing/sync-logs', [DomainPricingController::class, 'syncLogs']);
            Route::put('/domain-pricing/{domainPricing}', [DomainPricingController::class, 'update']);
            Route::delete('/domain-pricing/{domainPricing}', [DomainPricingController::class, 'destroy']);

            Route::get('/domain-pricing-settings', [DomainPricingSettingsController::class, 'show']);
            Route::put('/domain-pricing-settings', [DomainPricingSettingsController::class, 'update']);
            Route::put('/domain-pricing-settings/balance', [DomainPricingSettingsController::class, 'updateBalance']);

            Route::get('/naitalk-call/tenants', [NaitalkCallTenantController::class, 'index']);
            Route::post('/naitalk-call/tenants', [NaitalkCallTenantController::class, 'store']);
            Route::put('/naitalk-call/tenants/{tenant}', [NaitalkCallTenantController::class, 'update']);
            Route::post('/naitalk-call/tenants/{tenant}/rotate-key', [NaitalkCallTenantController::class, 'rotateKey']);
            Route::post('/naitalk-call/tenants/{tenant}/revoke-key', [NaitalkCallTenantController::class, 'revokeKey']);
            Route::get('/naitalk-call/clients', [NaitalkCallTenantController::class, 'searchClients']);
            Route::post('/naitalk-call/exchange-rate/refresh', [NaitalkCallTenantController::class, 'refreshExchangeRate']);
        });
    });
});
