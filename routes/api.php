<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AvatarController;
use App\Http\Controllers\Api\V1\BlogController;
use App\Http\Controllers\Api\V1\CounselingController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\DonationController;
use App\Http\Controllers\Api\V1\FaqController;
use App\Http\Controllers\Api\V1\LearningController;
use App\Http\Controllers\Api\V1\LibraryController;
use App\Http\Controllers\Api\V1\ChallengeController;
use App\Http\Controllers\Api\V1\JourneyController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\Matchmaker as MatchmakerApi;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\NikahBrowseController;
use App\Http\Controllers\Api\V1\NikahCounselorApplicationController;
use App\Http\Controllers\Api\V1\NikahFileController;
use App\Http\Controllers\Api\V1\NikahGuardianMessageController;
use App\Http\Controllers\Api\V1\NikahHireCounselorController;
use App\Http\Controllers\Api\V1\NikahInterestController;
use App\Http\Controllers\Api\V1\NikahMatchmakingController;
use App\Http\Controllers\Api\V1\NikahPaymentController;
use App\Http\Controllers\Api\V1\NikahProfileController;
use App\Http\Controllers\Api\V1\NikahSafetyController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\QuestionController;
use App\Http\Controllers\Api\V1\SupportMessageController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\QuranLiveController;
use App\Http\Controllers\Api\V1\TestimonialController;
use App\Http\Controllers\Api\V1\VolunteerController;
use App\Http\Controllers\Api\V1\WallController;
use Illuminate\Support\Facades\Route;

// Sallaamti mobile app — Phase 0 (auth foundation). Every route here is
// stateless bearer-token auth (Sanctum), not session — see
// AuthController's class docblock for why. Rate-limited the same as the
// web login/register/OTP routes to prevent credential-stuffing/OTP abuse.
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login');
        Route::post('otp/request', [AuthController::class, 'otpRequest'])->middleware('throttle:5,1')->name('otp.request');
        Route::post('otp/verify', [AuthController::class, 'otpVerify'])->middleware('throttle:10,1')->name('otp.verify');
        // Forgot password — same shape and throttles as the OTP pair above:
        // requesting a code is the scarcer action, submitting one is retried.
        Route::post('password/forgot', [AuthController::class, 'passwordForgot'])->middleware('throttle:5,1')->name('password.forgot');
        Route::post('password/reset', [AuthController::class, 'passwordReset'])->middleware('throttle:10,1')->name('password.reset');
        Route::post('social/google', [AuthController::class, 'socialGoogle'])->middleware('throttle:10,1')->name('social.google');
        Route::post('social/facebook', [AuthController::class, 'socialFacebook'])->middleware('throttle:10,1')->name('social.facebook');

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('me', [AuthController::class, 'me'])->name('me');
            Route::post('email/verify', [AuthController::class, 'emailVerify'])->middleware('throttle:10,1')->name('email.verify');
            Route::post('email/resend', [AuthController::class, 'emailResend'])->middleware('throttle:5,1')->name('email.resend');
        });
    });

    Route::get('faqs', [FaqController::class, 'index'])->name('faqs.index');
    Route::get('meta/country-states', [MetaController::class, 'countryStates'])->name('meta.country-states');
    Route::get('meta/cities', [MetaController::class, 'cities'])->name('meta.cities');
    Route::get('meta/nikah-counselor-application', [MetaController::class, 'nikahCounselorApplicationEnums'])->name('meta.nikah-counselor-application');
    Route::get('meta/app-version', [MetaController::class, 'appVersion'])->name('meta.app-version');

    // Guest "Apply to become a Nikah Counselor" — no account required, see
    // NikahCounselorApplicationController's class docblock. Throttled like
    // the auth endpoints above since it's an unauthenticated write.
    Route::post('nikah-counselor-application', [NikahCounselorApplicationController::class, 'store'])->middleware('throttle:5,1')->name('nikah-counselor-application.store');
    // Upload-as-you-pick (16 Nov 2026) — lets the NC app push the selfie to
    // the server the moment it's taken, well before the final submit, so a
    // slow connection doesn't cost the applicant their whole filled-in form.
    Route::post('nikah-counselor-application/selfie', [NikahCounselorApplicationController::class, 'uploadSelfie'])->middleware('throttle:10,1')->name('nikah-counselor-application.selfie');

    // Digital Library — free booklets, no login needed (mirrors the public
    // /library web page). Only the event counter write needs throttling.
    Route::prefix('library')->name('library.')->group(function () {
        Route::get('/', [LibraryController::class, 'index'])->name('index');
        Route::get('categories', [LibraryController::class, 'categories'])->name('categories');
        Route::get('{libraryItem:slug}', [LibraryController::class, 'show'])->name('show');
        Route::post('{libraryItem:slug}/event', [LibraryController::class, 'event'])->middleware('throttle:30,1')->name('event');
    });

    // Trends & Challenges (owner, 2 Dec 2026): list/detail public, join and
    // check-in need the member's token.
    Route::prefix('challenges')->name('challenges.')->group(function () {
        Route::get('/', [ChallengeController::class, 'index'])->name('index');
        Route::get('{challenge:slug}', [ChallengeController::class, 'show'])->name('show');
        Route::middleware(['auth:sanctum', 'active.api'])->group(function () {
            Route::post('{challenge:slug}/join', [ChallengeController::class, 'join'])->middleware('throttle:10,1')->name('join');
            Route::post('{challenge:slug}/checkin', [ChallengeController::class, 'checkin'])->middleware('throttle:10,1')->name('checkin');
        });
    });

    Route::middleware(['auth:sanctum', 'active.api'])->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
        // «سلامتی کا سفر»: levels, stars, badges (owner, 2 Dec 2026)
        Route::get('journey', [JourneyController::class, 'show'])->name('journey.show');
        Route::post('journey/referrer', [JourneyController::class, 'referrer'])->middleware('throttle:10,1')->name('journey.referrer');
        Route::post('journey/tasks/read', [JourneyController::class, 'markRead'])->middleware('throttle:20,1')->name('journey.tasks.read');
        Route::post('attendance', [JourneyController::class, 'attendance'])->middleware('throttle:20,1')->name('attendance.store');
        Route::get('avatar/{user}', [AvatarController::class, 'show'])->name('avatar');

        // Public profile, follow, block, mute, privacy (levels plan, Phase 2).
        Route::get('me/privacy', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'privacy'])->name('me.privacy');
        Route::patch('me/privacy', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'updatePrivacy'])->name('me.privacy.update');
        Route::get('me/follow-requests', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'requests'])->name('me.follow-requests');
        Route::prefix('members/{user}')->whereNumber('user')->name('members.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'show'])->name('show');
            Route::post('follow', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'follow'])->middleware('throttle:30,1')->name('follow');
            Route::delete('follow', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'unfollow'])->name('unfollow');
            Route::post('follow-request', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'answer'])->name('follow-request');
            Route::post('block', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'block'])->name('block');
            Route::post('mute', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'mute'])->name('mute');
            Route::get('{list}', [\App\Http\Controllers\Api\V1\MemberSocialController::class, 'people'])->whereIn('list', ['followers', 'following'])->name('people');
        });

        Route::prefix('profile')->name('profile.')->group(function () {
            Route::get('/', [ProfileController::class, 'show'])->name('show');
            Route::post('/', [ProfileController::class, 'update'])->name('update');
            Route::post('modules', [ProfileController::class, 'updateModules'])->name('modules.update');
            Route::post('notification-preferences', [ProfileController::class, 'updateNotificationPreferences'])->name('notification-preferences.update');
            Route::post('password', [ProfileController::class, 'updatePassword'])->name('password.update');
            Route::post('avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle:10,1')->name('avatar.update');
            // Google Play account deletion policy (1 Jan 2027): delete from inside the app.
            Route::post('delete-account', [ProfileController::class, 'deleteAccount'])->middleware('throttle:5,1')->name('delete-account');
        });

        // "Make a profile for my son/daughter" (owner, 12 Dec 2026).
        Route::get('family/children', [\App\Http\Controllers\Api\V1\FamilyController::class, 'index'])->name('family.children.index');
        Route::post('family/children', [\App\Http\Controllers\Api\V1\FamilyController::class, 'store'])->middleware('throttle:10,1')->name('family.children.store');
        Route::post('family/children/{child}/switch', [\App\Http\Controllers\Api\V1\FamilyController::class, 'switch'])->whereNumber('child')->middleware('throttle:30,1')->name('family.children.switch');

        Route::post('device-token', [DeviceTokenController::class, 'store'])->name('device-token.store');
        Route::delete('device-token', [DeviceTokenController::class, 'destroy'])->name('device-token.destroy');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
        Route::post('notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

        // Nikah — Phase 1. See NikahProfileController's class docblock for
        // why store() is a single upsert endpoint rather than named steps.
        Route::prefix('nikah')->name('nikah.')->group(function () {
            Route::get('profile', [NikahProfileController::class, 'show'])->name('profile.show');
            Route::post('profile', [NikahProfileController::class, 'store'])->name('profile.store');
            Route::post('profile/submit', [NikahProfileController::class, 'submit'])->name('profile.submit');
            Route::post('profile/extend-payment-deadline', [NikahProfileController::class, 'extendPaymentDeadline'])->name('profile.extend-payment-deadline');
            Route::post('payment', [NikahPaymentController::class, 'store'])->name('payment.store');

            Route::get('browse', [NikahBrowseController::class, 'index'])->name('browse.index');
            Route::get('my-score', [NikahBrowseController::class, 'myScore'])->name('my-score');
            Route::get('saved', [NikahBrowseController::class, 'savedProfiles'])->name('saved.index');
            Route::get('who-viewed-me', [NikahBrowseController::class, 'whoViewedMe'])->name('who-viewed-me');
            Route::get('profile/{profile}', [NikahBrowseController::class, 'show'])->name('browse.show');
            Route::post('profile/{profile}/save', [NikahBrowseController::class, 'toggleSave'])->name('browse.save');
            Route::get('file/{profile}/{type}', [NikahFileController::class, 'show'])->name('file');

            Route::post('interests/{profile}', [NikahInterestController::class, 'send'])->name('interests.send');
            Route::get('interests', [NikahInterestController::class, 'index'])->name('interests.index');
            Route::post('interests/{interest}/accept', [NikahInterestController::class, 'accept'])->name('interests.accept');
            Route::post('interests/{interest}/decline', [NikahInterestController::class, 'decline'])->name('interests.decline');
            // Owner, 1 Jan 2027: "requirements not met" report (App\Support\NikahInterestReports).
            Route::post('interests/{interest}/report', [NikahInterestController::class, 'report'])->middleware('throttle:30,1')->name('interests.report');
            Route::delete('interests/{interest}/cancel', [NikahInterestController::class, 'cancel'])->name('interests.cancel');

            Route::get('interests/{interest}/messages', [NikahGuardianMessageController::class, 'index'])->name('messages.index');
            Route::post('interests/{interest}/messages', [NikahGuardianMessageController::class, 'store'])->middleware(['throttle:30,1', 'email.verified.api'])->name('messages.store');

            Route::post('block/{profile}', [NikahSafetyController::class, 'block'])->name('block');
            Route::delete('block/{block}', [NikahSafetyController::class, 'unblock'])->name('unblock');
            Route::get('blocked', [NikahSafetyController::class, 'blockedList'])->name('blocked');
            Route::post('report/{profile}', [NikahSafetyController::class, 'report'])->name('report');
            Route::post('toggle-active', [NikahSafetyController::class, 'toggleActive'])->name('toggle-active');

            // Replacement for /p/{lead}'s matching/consent self-service —
            // see NikahMatchmakingController's class docblock.
            Route::get('matchmaking', [NikahMatchmakingController::class, 'overview'])->name('matchmaking.overview');
            Route::post('matchmaking/proposals/{proposal}/respond', [NikahMatchmakingController::class, 'respondToProposal'])->name('matchmaking.proposals.respond');
            Route::get('matchmaking/consents', [NikahMatchmakingController::class, 'consentRequests'])->name('matchmaking.consents.index');
            Route::post('matchmaking/consents/{consentRequest}/respond', [NikahMatchmakingController::class, 'respondToConsent'])->name('matchmaking.consents.respond');

            // Optional bridge into the counselor-assisted flow — a
            // self-service member choosing to bring in a Nikah Counselor.
            // See NikahHireCounselorController's class docblock.
            Route::get('counselors', [NikahHireCounselorController::class, 'counselors'])->name('counselors.index');
            Route::post('hire-counselor', [NikahHireCounselorController::class, 'hire'])->name('hire-counselor');
            Route::get('my-lead', [NikahHireCounselorController::class, 'myLead'])->name('my-lead');
            Route::get('lead-packages', [NikahHireCounselorController::class, 'packages'])->name('lead-packages');
            Route::post('lead-package', [NikahHireCounselorController::class, 'submitPackage'])->name('lead-package');
            Route::post('release-counselor', [NikahHireCounselorController::class, 'release'])->name('release-counselor');
        });

        // Counselor<->client messaging for a hired Lead — reachable by
        // either party (see NikahHireCounselorController::authorizeLeadParty()),
        // so this deliberately sits outside both the nikah.* and
        // matchmaker.* prefix groups rather than duplicated under each.
        Route::get('leads/{lead}/messages', [NikahHireCounselorController::class, 'messages'])->name('leads.messages.index');
        Route::post('leads/{lead}/messages', [NikahHireCounselorController::class, 'sendMessage'])->middleware(['throttle:30,1', 'email.verified.api'])->name('leads.messages.store');
        Route::post('leads/{lead}/report', [NikahHireCounselorController::class, 'report'])->name('leads.report');

        Route::prefix('volunteer')->name('volunteer.')->group(function () {
            Route::get('status', [VolunteerController::class, 'status'])->name('status');
            Route::post('apply', [VolunteerController::class, 'apply'])->name('apply');
            Route::get('certificate', [VolunteerController::class, 'certificate'])->name('certificate');
        });

        Route::prefix('donations')->name('donations.')->group(function () {
            Route::get('meta', [DonationController::class, 'meta'])->name('meta');
            Route::get('/', [DonationController::class, 'index'])->name('index');
            Route::post('/', [DonationController::class, 'store'])->middleware('throttle:5,60')->name('store');
        });

        Route::prefix('counseling')->name('counseling.')->group(function () {
            Route::get('meta', [CounselingController::class, 'meta'])->name('meta');
            Route::get('slots', [CounselingController::class, 'slots'])->name('slots');
            Route::get('bookings', [CounselingController::class, 'index'])->name('bookings.index');
            Route::post('bookings', [CounselingController::class, 'store'])->middleware('throttle:5,60')->name('bookings.store');
            Route::get('bookings/{booking}', [CounselingController::class, 'show'])->name('bookings.show');
            Route::post('bookings/{booking}/cancel', [CounselingController::class, 'cancel'])->name('bookings.cancel');
            Route::post('bookings/{booking}/reply', [CounselingController::class, 'reply'])->name('bookings.reply');
            Route::post('bookings/{booking}/rate', [CounselingController::class, 'rate'])->name('bookings.rate');
        });

        // The mobile side of QuranLiveCourseController (web) — see
        // QuranLiveController's class docblock for how admission collapses
        // the web's 3-step session wizard into one request.
        Route::prefix('quran-live')->name('quran-live.')->group(function () {
            Route::get('meta', [QuranLiveController::class, 'meta'])->name('meta');
            Route::get('courses', [QuranLiveController::class, 'courses'])->name('courses.index');
            Route::get('courses/{course}', [QuranLiveController::class, 'show'])->name('courses.show');
            Route::post('courses/{course}/admissions', [QuranLiveController::class, 'storeAdmission'])->middleware(['throttle:5,1', 'email.verified.api'])->name('admissions.store');
            Route::get('admissions/{admission}/subscription', [QuranLiveController::class, 'subscription'])->name('admissions.subscription.show');
            Route::post('admissions/{admission}/subscription', [QuranLiveController::class, 'storeSubscription'])->name('admissions.subscription.store');
            Route::post('admissions/{admission}/messages', [QuranLiveController::class, 'sendMessage'])->middleware(['throttle:30,1', 'email.verified.api'])->name('admissions.messages.store');
            Route::get('my-class', [QuranLiveController::class, 'myClass'])->name('my-class');
            Route::get('my-progress', [QuranLiveController::class, 'myProgress'])->name('my-progress');
        });

        // Self-paced learning — the same `courses` table the web serves at
        // /courses (track=quran) and /skills (track=skills), so one group
        // covers both dashboard entry points. See LearningController's class
        // docblock for why it isn't split per web controller.
        Route::prefix('learning')->name('learning.')->group(function () {
            Route::get('courses', [LearningController::class, 'courses'])->name('courses.index');
            Route::get('courses/{course}', [LearningController::class, 'show'])->name('courses.show');
            Route::post('courses/{course}/enroll', [LearningController::class, 'enroll'])->name('courses.enroll');
            Route::get('my-learning', [LearningController::class, 'myLearning'])->name('my-learning');

            Route::get('lessons/{lesson}', [LearningController::class, 'lesson'])->name('lessons.show');
            Route::post('lessons/{lesson}/complete', [LearningController::class, 'completeLesson'])->name('lessons.complete');

            Route::get('lessons/{lesson}/quiz', [LearningController::class, 'lessonQuiz'])->name('lessons.quiz.show');
            Route::post('lessons/{lesson}/quiz', [LearningController::class, 'submitLessonQuiz'])->name('lessons.quiz.submit');
            Route::get('courses/{course}/quiz', [LearningController::class, 'courseQuiz'])->name('courses.quiz.show');
            Route::post('courses/{course}/quiz', [LearningController::class, 'submitCourseQuiz'])->name('courses.quiz.submit');

            Route::post('courses/{course}/certificate', [LearningController::class, 'generateCertificate'])->name('courses.certificate');
            Route::post('courses/{course}/certificate-fee', [LearningController::class, 'submitCertificateFee'])->name('courses.certificate-fee');
            Route::get('certificates', [LearningController::class, 'certificates'])->name('certificates.index');
            Route::get('certificates/{certificate}/download', [LearningController::class, 'downloadCertificate'])->name('certificates.download');
        });

        // Community reading + member-authored content. Posts and Testimonials
        // both go through a review gate (see their controllers); Blog is
        // staff-authored, so it's read-only here.
        Route::prefix('blog')->name('blog.')->group(function () {
            Route::get('/', [BlogController::class, 'index'])->name('index');
            Route::get('{blogPost}', [BlogController::class, 'show'])->name('show');
        });

        Route::prefix('posts')->name('posts.')->group(function () {
            // 'mine' must be declared before '{post}', or it'd be swallowed
            // as a post id lookup — same ordering the web routes need.
            Route::get('mine', [PostController::class, 'mine'])->name('mine');
            Route::get('/', [PostController::class, 'index'])->name('index');
            Route::post('/', [PostController::class, 'store'])->middleware('throttle:5,60')->name('store');
            // Bound on id, not the model's slug route key — the app addresses
            // every other resource by id, and the slug is in the payload for
            // building the public share URL anyway.
            Route::get('{post:id}', [PostController::class, 'show'])->name('show');
            // POST rather than PUT: the app sends multipart for the cover
            // image, and PHP doesn't populate $_FILES on a PUT body.
            Route::post('{post:id}', [PostController::class, 'update'])->name('update');
            Route::delete('{post:id}', [PostController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('questions')->name('questions.')->group(function () {
            Route::get('mine', [QuestionController::class, 'mine'])->name('mine');
            Route::get('/', [QuestionController::class, 'index'])->name('index');
            Route::post('/', [QuestionController::class, 'store'])->middleware(['throttle:5,1', 'email.verified.api'])->name('store');
        });

        // Polled, not pushed — no persistent websocket process available
        // on this host (see the carousel video-length-cap decision for
        // the same hosting constraint).
        Route::prefix('support-messages')->name('support-messages.')->group(function () {
            Route::get('/', [SupportMessageController::class, 'index'])->name('index');
            Route::post('/', [SupportMessageController::class, 'store'])->middleware('throttle:10,1')->name('store');
        });

        Route::prefix('testimonials')->name('testimonials.')->group(function () {
            Route::get('mine', [TestimonialController::class, 'mine'])->name('mine');
            Route::get('/', [TestimonialController::class, 'index'])->name('index');
            Route::post('/', [TestimonialController::class, 'store'])->name('store');
            Route::post('{testimonial}', [TestimonialController::class, 'update'])->name('update');
            Route::delete('{testimonial}', [TestimonialController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('wall')->name('wall.')->group(function () {
            Route::get('/', [WallController::class, 'index'])->name('index');
            Route::get('saved', [WallController::class, 'saved'])->name('saved');
            Route::post('dua', [WallController::class, 'storeDua'])->middleware(['throttle:5,1', 'email.verified.api'])->name('dua.store');
            Route::post('{type}/{id}/react', [WallController::class, 'react'])->whereIn('type', ['dua', 'post'])->whereNumber('id')->name('react');
            Route::post('{type}/{id}/save', [WallController::class, 'save'])->whereIn('type', ['dua', 'post'])->whereNumber('id')->name('save');
            Route::post('{type}/{id}/vote', [WallController::class, 'vote'])->whereIn('type', ['dua', 'post'])->whereNumber('id')->name('vote');
            Route::get('{type}/{id}', [WallController::class, 'show'])->whereIn('type', ['dua', 'post'])->whereNumber('id')->name('show');
            Route::get('{type}/{id}/comments', [WallController::class, 'comments'])->whereIn('type', ['dua', 'post'])->whereNumber('id')->name('comments.index');
            Route::post('{type}/{id}/comments', [WallController::class, 'storeComment'])->whereIn('type', ['dua', 'post'])->whereNumber('id')->middleware('throttle:10,1')->name('comments.store');
            Route::delete('comments/{comment}', [WallController::class, 'destroyComment'])->name('comments.destroy');
            // Report a post or a comment (W1, 29 Dec 2026).
            Route::get('report-reasons', [WallController::class, 'reportReasons'])->name('report-reasons');
            Route::post('{type}/{id}/report', [WallController::class, 'report'])->whereIn('type', ['dua', 'post'])->whereNumber('id')->middleware('throttle:20,1')->name('report');
            Route::post('comments/{comment}/report', [WallController::class, 'reportComment'])->middleware('throttle:20,1')->name('comments.report');
            Route::patch('comments/{comment}', [WallController::class, 'updateComment'])->middleware('throttle:20,1')->name('comments.update');
        });

        // Nikah Counselor (matchmaker) app — see EnsureUserIsMatchmakerApi's
        // class docblock for why this uses its own 'api.matchmaker' gate
        // instead of the web-only 'matchmaker' alias.
        Route::prefix('matchmaker')->name('matchmaker.')->middleware(['api.matchmaker', 'nc.presence'])->group(function () {
            Route::get('dashboard', [MatchmakerApi\DashboardController::class, 'index'])->name('dashboard');

            // NC attendance (owner, 28 Dec 2026, Hissa 1): Online / Break / Offline,
            // the app's activity upload and today's figures.
            Route::get('presence', [MatchmakerApi\AttendanceController::class, 'presence'])->name('presence.show');
            Route::post('presence', [MatchmakerApi\AttendanceController::class, 'updatePresence'])->middleware('throttle:30,1')->name('presence.update');
            Route::post('activity/batch', [MatchmakerApi\AttendanceController::class, 'batch'])->middleware('throttle:30,1')->name('activity.batch');
            Route::get('today', [MatchmakerApi\AttendanceController::class, 'today'])->name('today');
            Route::get('daily-report', [MatchmakerApi\AttendanceController::class, 'dailyReport'])->name('daily-report.show');
            Route::post('daily-report', [MatchmakerApi\AttendanceController::class, 'submitDailyReport'])->middleware('throttle:20,1')->name('daily-report.store');
            Route::get('overview', [MatchmakerApi\AttendanceController::class, 'overview'])->name('overview');


            Route::get('clients', [MatchmakerApi\ClientController::class, 'index'])->name('clients.index');
            // A counselor's own requests to reopen a closed lead (28 Dec 2026).
            Route::get('reopen-requests', [MatchmakerApi\ClientController::class, 'reopenRequests'])->name('reopen-requests');
            Route::post('clients', [MatchmakerApi\ClientController::class, 'store'])->name('clients.store');
            Route::get('clients/{lead}', [MatchmakerApi\ClientController::class, 'show'])->name('clients.show');
            Route::patch('clients/{lead}', [MatchmakerApi\ClientController::class, 'update'])->name('clients.update');
            Route::post('clients/{lead}/quick-update', [MatchmakerApi\ClientController::class, 'quickUpdate'])->name('clients.quick-update');
            Route::post('clients/{lead}/contact', [MatchmakerApi\ClientController::class, 'contactAction'])->middleware('throttle:60,1')->name('clients.contact');
            Route::post('clients/{lead}/link-profile', [MatchmakerApi\ClientController::class, 'linkProfile'])->name('clients.link-profile');
            Route::post('clients/{lead}/shortlist', [MatchmakerApi\ClientController::class, 'addToShortlist'])->name('clients.shortlist.add')->middleware('feature:shortlist');
            Route::delete('clients/{lead}/shortlist/{item}', [MatchmakerApi\ClientController::class, 'removeFromShortlist'])->name('clients.shortlist.remove')->middleware('feature:shortlist');
            Route::post('clients/{lead}/shortlist/{item}/finalize', [MatchmakerApi\ClientController::class, 'finalizeShortlistItem'])->name('clients.shortlist.finalize')->middleware('feature:shortlist');
            Route::post('clients/{lead}/requirements', [MatchmakerApi\ClientController::class, 'saveRequirement'])->name('clients.requirements.save')->middleware('feature:requirements');
            Route::post('clients/{lead}/package-payment', [MatchmakerApi\ClientController::class, 'submitPackagePayment'])->name('clients.package-payment.submit')->middleware('feature:packages');

            Route::post('clients/{lead}/consents', [MatchmakerApi\ClientController::class, 'recordConsent'])->name('clients.consents.record')->middleware('feature:consent');
            Route::post('clients/{lead}/consents/request', [MatchmakerApi\ClientController::class, 'requestConsent'])->name('clients.consents.request')->middleware('feature:consent');
            Route::post('clients/{lead}/consents/{consent}/revoke', [MatchmakerApi\ClientController::class, 'revokeConsent'])->name('clients.consents.revoke')->middleware('feature:consent');
            Route::post('clients/{lead}/set-password', [MatchmakerApi\ClientController::class, 'setLoginPassword'])->name('clients.set-password');

            Route::post('clients/{lead}/proposal-batches', [MatchmakerApi\ClientController::class, 'createBatch'])->name('clients.batches.create')->middleware('feature:proposal_batch');
            Route::post('clients/{lead}/proposal-batches/{batch}/proposals', [MatchmakerApi\ClientController::class, 'addProposal'])->name('clients.batches.proposals.add')->middleware('feature:proposal_batch');
            Route::delete('clients/{lead}/proposal-batches/{batch}/proposals/{proposal}', [MatchmakerApi\ClientController::class, 'removeProposal'])->name('clients.batches.proposals.remove')->middleware('feature:proposal_batch');
            Route::post('clients/{lead}/proposal-batches/{batch}/send', [MatchmakerApi\ClientController::class, 'sendBatch'])->name('clients.batches.send')->middleware('feature:proposal_batch');

            // Stateless walk-in registration — see ClientProfileController's class docblock
            Route::get('clients/{lead}/profile', [MatchmakerApi\ClientProfileController::class, 'show'])->name('clients.profile.show');
            Route::post('clients/{lead}/profile', [MatchmakerApi\ClientProfileController::class, 'store'])->name('clients.profile.store');
            Route::post('clients/{lead}/profile/payment', [MatchmakerApi\ClientProfileController::class, 'payment'])->name('clients.profile.payment');
            Route::get('clients/{lead}/profile/file/{type}', [MatchmakerApi\ClientFileController::class, 'show'])->name('clients.profile.file');

            Route::get('browse', [MatchmakerApi\NikahBrowseController::class, 'index'])->name('browse.index')->middleware('feature:browse');
            Route::get('browse/{profile}', [MatchmakerApi\NikahBrowseController::class, 'show'])->name('browse.show')->middleware('feature:browse');
            Route::post('browse/{profile}/request-contact', [MatchmakerApi\NikahBrowseController::class, 'requestContact'])->name('browse.request-contact')->middleware('feature:browse');

            Route::get('interests', [MatchmakerApi\InterestController::class, 'index'])->name('interests.index');
            Route::post('interests/{interest}/accept', [MatchmakerApi\InterestController::class, 'accept'])->name('interests.accept');
            Route::post('interests/{interest}/decline', [MatchmakerApi\InterestController::class, 'decline'])->name('interests.decline');

            Route::get('commissions', [MatchmakerApi\CommissionController::class, 'index'])->name('commissions.index');
            Route::get('withdrawals', [MatchmakerApi\CommissionController::class, 'withdrawals'])->name('withdrawals.index');
            Route::post('withdrawals', [MatchmakerApi\CommissionController::class, 'requestWithdrawal'])->middleware('throttle:10,1')->name('withdrawals.store');
            Route::get('performance', [MatchmakerApi\PerformanceController::class, 'index'])->name('performance.index');
            Route::get('referral', [MatchmakerApi\ReferralController::class, 'show'])->name('referral.show')->middleware('feature:referral');
            Route::get('meta/enums', [MatchmakerApi\MetaController::class, 'enums'])->name('meta.enums');
            Route::get('meta/payment-accounts', [MatchmakerApi\MetaController::class, 'paymentAccounts'])->name('meta.payment-accounts');
            Route::get('meta/packages', [MatchmakerApi\MetaController::class, 'packages'])->name('meta.packages');

            Route::post('device-token', [MatchmakerApi\DeviceTokenController::class, 'store'])->name('device-token.store');
            Route::delete('device-token', [MatchmakerApi\DeviceTokenController::class, 'destroy'])->name('device-token.destroy');

            Route::get('notifications', [MatchmakerApi\NotificationController::class, 'index'])->name('notifications.index');
            Route::get('notifications/unread-count', [MatchmakerApi\NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
            // Customer service verify queue (audit CS2 b, 25 Dec 2026): new endpoints only
            Route::get('verify-queue', [MatchmakerApi\CustomerServiceController::class, 'queue'])->name('csr.queue');
            Route::post('verify/{profile}/approve', [MatchmakerApi\CustomerServiceController::class, 'approve'])->name('csr.approve');
            Route::post('verify/{profile}/reject', [MatchmakerApi\CustomerServiceController::class, 'reject'])->name('csr.reject');
            Route::get('verify/{profile}/receipt', [MatchmakerApi\CustomerServiceController::class, 'receipt'])->name('csr.receipt');
            Route::post('notifications/{id}/read', [MatchmakerApi\NotificationController::class, 'markRead'])->name('notifications.read');
            Route::post('notifications/read-all', [MatchmakerApi\NotificationController::class, 'markAllRead'])->name('notifications.read-all');

            Route::get('certificate', [MatchmakerApi\CertificateController::class, 'show'])->name('certificate.show')->middleware('feature:certificate');
            Route::get('certificate/download', [MatchmakerApi\CertificateController::class, 'download'])->name('certificate.download')->middleware('feature:certificate');
            Route::post('certificate/request-dispatch', [MatchmakerApi\CertificateController::class, 'requestDispatch'])->name('certificate.request-dispatch')->middleware('feature:certificate');

            // Training Guide + Quiz (15 Nov 2026 addendum) — ungated, visible
            // at every stage: a trainee takes it to auto-promote
            // training→assessed, but anyone (already-certified included)
            // can re-read the guide and see their own past scores any time.
            Route::get('training/quiz', [MatchmakerApi\TrainingQuizController::class, 'questions'])->name('training.quiz.questions');
            Route::post('training/quiz/submit', [MatchmakerApi\TrainingQuizController::class, 'submit'])->name('training.quiz.submit');
            Route::get('training/quiz/attempts', [MatchmakerApi\TrainingQuizController::class, 'attempts'])->name('training.quiz.attempts');
        });

        // Deliberately outside the 'api.matchmaker' gate above —
        // ApplicationController::show() self-scopes to auth()->id()'s own
        // application, so no role check is needed, and a not-yet-certified
        // applicant (no 'matchmaker' role yet) must still be able to read
        // their own status: this is what the app's post-login "application
        // pending" waiting screen polls.
        Route::get('matchmaker/application', [MatchmakerApi\ApplicationController::class, 'show'])->name('matchmaker.application.show');
    });
});