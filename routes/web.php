<?php

use App\Http\Controllers\NewsletterUnsubscribeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\NikahProfileController;
use App\Http\Controllers\NikahProfileWizardController;
use App\Http\Controllers\Admin\NikahProfileWizardController as AdminNikahProfileWizardController;
use App\Http\Controllers\Admin\NikahVerificationController;
use App\Http\Controllers\NikahInterestController;
use App\Http\Controllers\NikahFileController;
use App\Http\Controllers\NikahPhotoController;
use App\Http\Controllers\UserAvatarController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\WallController;
use App\Http\Controllers\Admin\DuaWallAdminController;
use App\Http\Controllers\Admin\CommunityPostController;
use App\Http\Controllers\Admin\BulkMessageController;
use App\Http\Controllers\Admin\SocialIntegrationController;
use App\Http\Controllers\NikahPaymentController;
use App\Http\Controllers\NikahSafetyController;
use App\Http\Controllers\NikahGuardianMessageController;
use App\Http\Controllers\Admin\NikahPaymentAdminController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\Admin\CourseAdminController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\Admin\QuizAdminController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\QuranLiveCourseController;
use App\Http\Controllers\QuranSubscriptionFileController;
use App\Http\Controllers\Admin\QuranLiveCourseAdminController;
use App\Http\Controllers\Admin\QuranClassGroupAdminController;
use App\Http\Controllers\Teacher\QuranTeacherController;
use App\Http\Controllers\VolunteerController;
use App\Http\Controllers\Admin\VolunteerAdminController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\Admin\DonationAdminController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SystemMaintenanceController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\SubscriberAdminController;
use App\Http\Controllers\SubscriberController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\EditorImageController;
use App\Http\Controllers\Admin\TeamMemberController;
use App\Http\Controllers\Admin\DailyContentController;
use App\Http\Controllers\Admin\CertificateAdminController;
use App\Http\Controllers\LanguageSwitchController;
use App\Http\Controllers\Admin\LanguageController;
use App\Http\Controllers\Admin\TranslationController;
use App\Http\Controllers\CounselingBookingController;
use App\Http\Controllers\Counselor\AvailabilityController as CounselorAvailabilityController;
use App\Http\Controllers\Counselor\BookingController as CounselorBookingController;
use App\Http\Controllers\Admin\CounselingBookingAdminController;

// ============================================================
// PUBLIC ROUTES (no auth required)
// ============================================================

Route::get('/language/switch/{code}', [LanguageSwitchController::class, 'switch'])->name('language.switch');

Route::get('/', function () {
    // Facebook-style: a logged-in visitor never sees the marketing/login
    // page at all, they land on their dashboard immediately.
    if (\Illuminate\Support\Facades\Auth::check()) {
        return redirect()->route('dashboard');
    }

    $banners = \Illuminate\Support\Facades\Cache::remember('home.banners', 300, fn () => \App\Models\Banner::active()->get());

    return view('index', compact('banners'));
})->name('index');

Route::get('/newsletter/unsubscribe/{user}', [NewsletterUnsubscribeController::class, 'unsubscribe'])
    ->middleware('signed')
    ->name('newsletter.unsubscribe');

// Static pages
Route::get('/about', function () {
    $teamMembers = \App\Models\TeamMember::active()->orderBy('order')->get();
    $testimonials = \App\Models\Testimonial::published()->orderBy('order')->get();
    $previewCourses = \App\Models\Course::where('is_published', true)->take(4)->get();
    return view('about', compact('teamMembers', 'testimonials', 'previewCourses'));
});
// Retired — content now lives on the unified Wall, filtered by tag. Kept as
// redirects (not a 404) since these URLs may be bookmarked/indexed.
Route::get('/activities', fn() => redirect('/wall?tag=Activity', 301));
Route::get('/events', fn() => redirect('/wall?tag=Event', 301));
Route::get('/sermons', fn() => redirect('/wall?tag=Sermon', 301));
Route::get('/team', function () {
    $teamMembers = \App\Models\TeamMember::active()->orderBy('order')->get();
    return view('team', compact('teamMembers'));
});
Route::get('/testimonial', fn() => view('testimonial'));
Route::get('/contact', fn() => view('contact'));
// Next step after a Facebook/Instagram lead form: choose WhatsApp or the Google Play app (noindex)
Route::get('/rishta/agla-qadam', fn() => view('rishta-next'))->name('rishta.next');
Route::get('/privacy-policy', fn() => view('privacy-policy'))->name('privacy-policy');
// Public on purpose — this is the URL Play Console's Data Safety form
// requires for account deletion, and Google's own crawler checks it while
// logged out. It must explain the steps in plain text rather than being
// the actual (auth-gated) settings page itself, which returns 403 to an
// anonymous visitor.
Route::get('/delete-account', fn() => view('delete-account'))->name('delete-account');
Route::get('/terms-of-service', fn() => view('terms-of-service'))->name('terms-of-service');
// Payment gateway requirements (1 Jan 2027): refund, service delivery, services with prices.
Route::get('/refund-policy', fn() => view('refund-policy'))->name('refund-policy');
Route::get('/service-policy', fn() => view('service-policy'))->name('service-policy');
Route::get('/services', fn() => view('services'))->name('services');

// Public module pages (browsable without login)
// The bare /nikah URL has no page of its own — only POST /nikah (profile
// creation, auth-gated, further down) was ever registered on that exact
// path, so a visitor landing here directly (a marketing link, SEO article,
// or just typing the obvious URL) got a bare 405 instead of a page. Redirect
// to the one existing public page about the module.
Route::get('/nikah', fn () => redirect()->route('nikah.packages'))->name('nikah.landing');
Route::get('/nikah/packages', function () {
    $packages = \App\Models\NikahPackage::public()->ordered()->get();

    return view('nikah.packages', compact('packages'));
})->name('nikah.packages');
Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/{course:slug}', [CourseController::class, 'show'])->name('courses.show');
Route::get('/skills', [\App\Http\Controllers\SkillsController::class, 'index'])->name('skills.index');
Route::get('/quran-live', [QuranLiveCourseController::class, 'index'])->name('quran-live.index');
Route::get('/quran-live/{course}', [QuranLiveCourseController::class, 'show'])->name('quran-live.show');

// Blog (public reading)
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{blog_post:slug}', [BlogController::class, 'show'])->name('blog.show');
// Sallaamti Library: free booklets + Manhaj/Manshoor PDFs (owner, 13 Nov 2026)
// Trends & Challenges (owner, 2 Dec 2026)
Route::get('/challenges', [\App\Http\Controllers\ChallengeController::class, 'index'])->name('challenges.index');
Route::get('/c/{challenge:slug}', [\App\Http\Controllers\ChallengeController::class, 'show'])->name('challenges.show');
Route::middleware(['auth', 'throttle:10,1'])->group(function () {
    Route::post('/c/{challenge:slug}/join', [\App\Http\Controllers\ChallengeController::class, 'join'])->name('challenges.join');
    Route::post('/c/{challenge:slug}/checkin', [\App\Http\Controllers\ChallengeController::class, 'checkin'])->name('challenges.checkin');
});
Route::get('/library', [\App\Http\Controllers\LibraryController::class, 'index'])->name('library.index');
Route::get('/library/{libraryItem:slug}', [\App\Http\Controllers\LibraryController::class, 'show'])->name('library.show');
Route::get('/library/{libraryItem:slug}/download', [\App\Http\Controllers\LibraryController::class, 'download'])->name('library.download');
Route::middleware('throttle:5,1')->group(function () {
    Route::post('/donate', [DonationController::class, 'store'])->name('donate.store');
    Route::post('/volunteer', [VolunteerController::class, 'store'])->name('volunteer.store');
    Route::post('/nikah-counselor/apply', [\App\Http\Controllers\NikahCounselorApplicationController::class, 'store'])->name('nikah-counselor.store');
});
// Volunteer (guests can apply)
Route::get('/volunteer', [VolunteerController::class, 'create'])->name('volunteer.create');

// Become a Nikah Counselor / matchmaker representative (guests can apply — see project_matchmaker_hiring_document)
Route::get('/nikah-counselor/apply', [\App\Http\Controllers\NikahCounselorApplicationController::class, 'create'])->name('nikah-counselor.create');
Route::get('/nikah-counselor/thank-you', [\App\Http\Controllers\NikahCounselorApplicationController::class, 'thankYou'])->name('nikah-counselor.thank-you');

// Donation (guests can donate)
Route::get('/donate', [DonationController::class, 'create'])->name('donate.create');
// Where donations go: fund totals and expenses with receipts (donation transparency).
Route::get('/transparency', function () {
    $months = \App\Models\FundExpense::with('fund')->orderByDesc('spent_on')->orderByDesc('id')->limit(500)->get()
        ->groupBy(fn ($e) => $e->spent_on->format('Y-m'));

    return view('transparency.index', ['totals' => \App\Services\DonationTransparency::fundTotals(), 'months' => $months]);
})->name('transparency');
Route::get('/donate/{donation}/thank-you', [DonationController::class, 'thankYou'])->name('donate.thank-you');

Route::middleware('throttle:10,1')->group(function () {
    Route::post('/contact', [ContactController::class, 'store'])->name('contact.store');
    Route::post('/subscribe', [SubscriberController::class, 'store'])->name('subscribe');
});

// Newsletter — subscribe is above under throttle:10,1 (the /subscribe route);
// verify/unsubscribe both use the subscriber's own token, never a raw ID.
Route::get('/subscriber/verify/{token}', [SubscriberController::class, 'verify'])->name('subscriber.verify');
Route::get('/subscriber/unsubscribe/{token}', [SubscriberController::class, 'unsubscribe'])->name('subscriber.unsubscribe');

// Sallaamti Wall — guest-readable (good top-of-funnel content), posting/
// reacting requires login (see the auth-gated routes further down). One
// unified feed for duas + admin-authored posts (activities/events/sermons),
// filterable by tag via ?tag=.
Route::get('/wall', [WallController::class, 'index'])->name('wall.index');
Route::get('/wall/{duaRequest}/comments', [WallController::class, 'comments'])->name('wall.comments');
Route::get('/wall/post/{communityPost}/comments', [WallController::class, 'postComments'])->name('wall.post.comments');
// Standalone single-item pages — what a member's "Share" button links to.
Route::get('/wall/dua/{duaRequest}', [WallController::class, 'showDua'])->name('wall.dua.show');
Route::get('/wall/post/{communityPost}', [WallController::class, 'showPost'])->name('wall.post.show');
// A member's invite link (levels plan): the TrackReferralLink middleware
// remembers the code; visitors land on sign-up, members on the home page.
Route::get('/r/{code}', function (string $code) {
    return redirect()->to((auth()->check() ? url('/') : route('register')) . '?ref=' . urlencode(strtoupper($code)));
})->where('code', '[A-Za-z0-9]{4,12}')->name('referral.link');
// A member's public profile (levels plan, Phase 2); what it shows follows their privacy settings.
Route::get('/members/{user}', [\App\Http\Controllers\MemberProfileController::class, 'show'])->whereNumber('user')->name('members.show');

// Public Posts — any logged-in member/staff can submit one (admin approval
// required unless the author already holds posts.manage), and every
// published post gets its own shareable public URL. Also doubles as a
// lightweight public "author page" per user (name/avatar/short bio) via
// /posts/author/{username} — both are real indexable URLs, growing the
// site's public URL count for SEO/social sharing. Static segments
// (create/mine) must be registered before the {post:slug} wildcard below,
// or "create"/"mine" would be swallowed as a slug lookup and 404.
Route::get('/posts', [\App\Http\Controllers\PostController::class, 'index'])->name('posts.index');
Route::get('/posts/author/{user:username}', [\App\Http\Controllers\PostController::class, 'byAuthor'])->name('posts.by-author');
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/posts/create', [\App\Http\Controllers\PostController::class, 'create'])->name('posts.create');
    Route::post('/posts', [\App\Http\Controllers\PostController::class, 'store'])->middleware('throttle:5,60')->name('posts.store');
    Route::get('/posts/mine', [\App\Http\Controllers\PostController::class, 'mine'])->name('posts.mine');
    Route::get('/posts/{post:slug}/edit', [\App\Http\Controllers\PostController::class, 'edit'])->name('posts.edit');
    Route::put('/posts/{post:slug}', [\App\Http\Controllers\PostController::class, 'update'])->name('posts.update');
    Route::delete('/posts/{post:slug}', [\App\Http\Controllers\PostController::class, 'destroy'])->name('posts.destroy');
});
Route::get('/posts/{post:slug}', [\App\Http\Controllers\PostController::class, 'show'])->name('posts.show');

// Member Testimonials — any logged-in member can submit one; it appears on
// the public /testimonial page once an admin approves it (see
// Admin\TestimonialController::approve/reject). Static segments (create/
// mine) must come before the {testimonial} wildcard, same reasoning as
// the Posts block above.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/testimonials/create', [\App\Http\Controllers\TestimonialController::class, 'create'])->name('testimonials.create');
    Route::post('/testimonials', [\App\Http\Controllers\TestimonialController::class, 'store'])->name('testimonials.store');
    Route::get('/testimonials/mine', [\App\Http\Controllers\TestimonialController::class, 'mine'])->name('testimonials.mine');
    Route::get('/testimonials/{testimonial}/edit', [\App\Http\Controllers\TestimonialController::class, 'edit'])->name('testimonials.edit');
    Route::put('/testimonials/{testimonial}', [\App\Http\Controllers\TestimonialController::class, 'update'])->name('testimonials.update');
    Route::delete('/testimonials/{testimonial}', [\App\Http\Controllers\TestimonialController::class, 'destroy'])->name('testimonials.destroy');
});

// Certificate verification (public — no login needed)
Route::get('/verify-certificate/{certificateNumber?}', [CertificateController::class, 'verify'])->name('certificate.verify');

// Nikah profile sharing (public teaser — no login needed)
Route::get('/nikah/p/{token}', [NikahProfileController::class, 'publicView'])->name('nikah.public-view');

// XML sitemap
Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index'])->name('sitemap');

// ============================================================
// AUTHENTICATED USER ROUTES
// ============================================================

Route::middleware(['auth', 'verified'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    // «سلامتی کا سفر»: levels, stars, badges (owner, 2 Dec 2026)
    Route::get('/my-journey', function () {
        \App\Services\MemberJourney::recordAttendance(auth()->user(), 'web');

        return view('journey.show', ['j' => \App\Services\MemberJourney::for(auth()->user(), 'ur')]);
    })->name('journey.show');
    // Daily task "read today's verse or hadith" on the website.
    Route::post('/my-journey/read', function () {
        \App\Services\DailyTasks::mark(auth()->id(), 'read');

        return back()->with('status', __("db.MashaAllah! Today's task is done."));
    })->middleware('throttle:20,1')->name('journey.tasks.read');

    // A user can hold more than one staff role at once (e.g. counselor +
    // matchmaker). The generic /dashboard above always resolves to a single
    // role's panel by priority order, so it can't be the target of a
    // role-specific "My Dashboard" nav link — this gives the Matchmaking
    // dropdown a link that always lands on the matchmaker panel regardless
    // of what other roles the account has.
    Route::get('/dashboard/matchmaker', [DashboardController::class, 'matchmaker'])->name('dashboard.matchmaker');

    // User Guide — tabbed documentation, one tab per role the visitor
    // actually holds (see UserGuideController).
    Route::get('/guide', [\App\Http\Controllers\UserGuideController::class, 'index'])->name('guide.index');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/modules', [ProfileController::class, 'updateModules'])->name('profile.modules.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::patch('/profile/privacy', [\App\Http\Controllers\MemberProfileController::class, 'updatePrivacy'])->name('profile.privacy.update');
    Route::post('/members/{user}/follow', [\App\Http\Controllers\MemberProfileController::class, 'follow'])->whereNumber('user')->middleware('throttle:30,1')->name('members.follow');
    Route::delete('/members/{user}/follow', [\App\Http\Controllers\MemberProfileController::class, 'unfollow'])->whereNumber('user')->name('members.unfollow');
    Route::post('/members/{user}/follow-request', [\App\Http\Controllers\MemberProfileController::class, 'answer'])->whereNumber('user')->name('members.follow-request');
    Route::post('/members/{user}/block', [\App\Http\Controllers\MemberProfileController::class, 'block'])->whereNumber('user')->name('members.block');
    Route::post('/members/{user}/mute', [\App\Http\Controllers\MemberProfileController::class, 'mute'])->whereNumber('user')->name('members.mute');

    // "Make a profile for my son/daughter" (owner, 12 Dec 2026).
    Route::get('/family', [\App\Http\Controllers\FamilyController::class, 'index'])->name('family.index');
    Route::post('/family/children', [\App\Http\Controllers\FamilyController::class, 'store'])->middleware('throttle:10,1')->name('family.children.store');
    Route::post('/family/children/{child}/switch', [\App\Http\Controllers\FamilyController::class, 'switch'])->whereNumber('child')->name('family.children.switch');
    Route::post('/family/switch-back', [\App\Http\Controllers\FamilyController::class, 'switchBack'])->name('family.switch-back');

    // Avatar
    Route::get('/user/avatar/{user}', [UserAvatarController::class, 'show'])->name('user.avatar');

    // Notifications
    Route::post('/notifications/mark-all-read', function () {
        Auth::user()->unreadNotifications->markAsRead();
        \App\Support\UnreadNotifications::forget(Auth::id());
        return back();
    })->name('notifications.markAllRead');

    // Web Push subscriptions
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    // Sallaamti Wall — posting and reacting (viewing the wall itself is public, see above)
    Route::post('/wall', [WallController::class, 'store'])->middleware('throttle:5,1')->name('wall.store');
    Route::post('/wall/{duaRequest}/react', [WallController::class, 'react'])->name('wall.react');
    Route::post('/wall/post/{communityPost}/react', [WallController::class, 'postReact'])->name('wall.post.react');
    Route::post('/wall/post/{communityPost}/vote', [WallController::class, 'postVote'])->name('wall.post.vote');
    Route::get('/wall/saved', [WallController::class, 'saved'])->name('wall.saved');
    Route::post('/wall/{duaRequest}/save', [WallController::class, 'save'])->name('wall.save');
    Route::post('/wall/post/{communityPost}/save', [WallController::class, 'postSave'])->name('wall.post.save');
    Route::post('/wall/{duaRequest}/comments', [WallController::class, 'storeComment'])->middleware('throttle:10,1')->name('wall.comments.store');
    Route::post('/wall/post/{communityPost}/comments', [WallController::class, 'storePostComment'])->middleware('throttle:10,1')->name('wall.post.comments.store');
    Route::post('/wall/report', [WallController::class, 'report'])->middleware('throttle:20,1')->name('wall.report');
    Route::delete('/comments/{comment}', [WallController::class, 'destroyComment'])->name('comments.destroy');
    Route::patch('/comments/{comment}', [WallController::class, 'updateComment'])->middleware('throttle:20,1')->name('comments.update');

    // --- NIKAH MODULE ---
    Route::middleware('nikah.activity')->group(function () {
    Route::get('/nikah/create', [NikahProfileWizardController::class, 'start'])->name('nikah.create');
    Route::get('/nikah/create/step/{step}', [NikahProfileWizardController::class, 'showStep'])->name('nikah.create.step');
    Route::post('/nikah/create/step/{step}', [NikahProfileWizardController::class, 'saveStep'])->name('nikah.create.step.save');
    Route::get('/nikah/create/review', [NikahProfileWizardController::class, 'review'])->name('nikah.create.review');
    Route::post('/nikah/create/finalize', [NikahProfileWizardController::class, 'finalize'])->name('nikah.create.finalize');
    Route::post('/nikah', [NikahProfileController::class, 'store'])->name('nikah.store');
    Route::get('/nikah/my-profile', [NikahProfileController::class, 'show'])->name('nikah.show');
    Route::get('/nikah/my-profile/edit', [NikahProfileController::class, 'edit'])->name('nikah.edit');
    Route::put('/nikah/my-profile', [NikahProfileController::class, 'update'])->name('nikah.update');
    Route::get('/nikah/browse', [NikahProfileController::class, 'browse'])->name('nikah.browse');
    Route::get('/nikah/saved', [NikahProfileController::class, 'saved'])->name('nikah.saved');
    Route::post('/nikah/save/{profile}', [NikahProfileController::class, 'toggleSave'])->name('nikah.save');
    Route::get('/nikah/profile/{profile}', [NikahProfileController::class, 'view'])->name('nikah.profile.view');
    Route::get('/nikah/file/{profile}/{type}', [NikahFileController::class, 'show'])->name('nikah.file');
    Route::post('/nikah/interest/{profile}', [NikahInterestController::class, 'send'])->name('nikah.interest.send');
    Route::get('/nikah/interests', [NikahInterestController::class, 'index'])->name('nikah.interests');
    Route::post('/nikah/interests/{interest}/accept', [NikahInterestController::class, 'accept'])->name('nikah.interest.accept');
    Route::post('/nikah/interests/{interest}/decline', [NikahInterestController::class, 'decline'])->name('nikah.interest.decline');
    Route::post('/nikah/interests/{interest}/report', [NikahInterestController::class, 'report'])->middleware('throttle:30,1')->name('nikah.interest.report');
    Route::delete('/nikah/interests/{interest}/cancel', [NikahInterestController::class, 'cancel'])->name('nikah.interest.cancel');
    Route::get('/nikah/interests/{interest}/messages', [NikahGuardianMessageController::class, 'show'])->name('nikah.messages.show');
    Route::post('/nikah/interests/{interest}/messages', [NikahGuardianMessageController::class, 'store'])->middleware('throttle:30,1')->name('nikah.messages.store');
    Route::get('/nikah/payment', [NikahPaymentController::class, 'show'])->name('nikah.payment');
    Route::post('/nikah/payment', [NikahPaymentController::class, 'store'])->name('nikah.payment.store');
    Route::post('/nikah/hire-counselor', [\App\Http\Controllers\NikahHireCounselorController::class, 'hire'])->name('nikah.hire-counselor');
    Route::post('/nikah/package-payment', [\App\Http\Controllers\NikahHireCounselorController::class, 'submitPackage'])->name('nikah.package-payment.store');
    Route::post('/nikah/release-counselor', [\App\Http\Controllers\NikahHireCounselorController::class, 'release'])->name('nikah.release-counselor');
    Route::post('/nikah/photos', [NikahPhotoController::class, 'store'])->name('nikah.photos.store');
    Route::delete('/nikah/photos/{photo}', [NikahPhotoController::class, 'destroy'])->name('nikah.photos.destroy');
    Route::post('/nikah/photos/{photo}/primary', [NikahPhotoController::class, 'setPrimary'])->name('nikah.photos.primary');
    Route::get('/nikah/photos/{photo}', [NikahPhotoController::class, 'show'])->name('nikah.photos.show');
    Route::post('/nikah/block/{profile}', [NikahSafetyController::class, 'block'])->name('nikah.block');
    Route::get('/nikah/blocked', [NikahSafetyController::class, 'blockedList'])->name('nikah.blocked');
    Route::delete('/nikah/block/{block}', [NikahSafetyController::class, 'unblock'])->name('nikah.unblock');
    Route::post('/nikah/report/{profile}', [NikahSafetyController::class, 'report'])->name('nikah.report');
    Route::post('/nikah/toggle-active', [NikahSafetyController::class, 'toggleActive'])->name('nikah.toggle-active');
    Route::post('/nikah/extend-payment-deadline', [NikahSafetyController::class, 'extendPaymentDeadline'])->name('nikah.extend-payment-deadline');
    });

    // --- QURAN COURSES ---
    Route::post('/courses/{course:slug}/enroll', [CourseController::class, 'enroll'])->name('courses.enroll');
    Route::get('/my-learning', [CourseController::class, 'myLearning'])->name('courses.my-learning');
    Route::get('/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
    Route::post('/lessons/{lesson}/complete', [LessonController::class, 'complete'])->name('lessons.complete');
    Route::get('/courses/{course:slug}/quiz', [QuizController::class, 'show'])->name('quiz.show');
    Route::post('/courses/{course:slug}/quiz', [QuizController::class, 'submit'])->name('quiz.submit');
    Route::get('/lessons/{lesson}/quiz', [QuizController::class, 'showLessonQuiz'])->name('lesson.quiz.show');
    Route::post('/lessons/{lesson}/quiz', [QuizController::class, 'submitLessonQuiz'])->name('lesson.quiz.submit');
    Route::post('/courses/{course:slug}/certificate', [CertificateController::class, 'generate'])->name('certificate.generate');
    // Digital Skills certificate fee, paid before the final test (owner, 25 Dec 2026).
    Route::get('/courses/{course:slug}/certificate-fee', [\App\Http\Controllers\CourseFeeController::class, 'show'])->name('courses.certificate-fee');
    Route::post('/courses/{course:slug}/certificate-fee', [\App\Http\Controllers\CourseFeeController::class, 'store'])->name('courses.certificate-fee.store');
    Route::get('/certificates/{certificate}/download', [CertificateController::class, 'download'])->name('certificate.download');
    Route::get('/my-certificates', [CertificateController::class, 'index'])->name('certificate.index');
    Route::get('/my-quran-progress', [QuranLiveCourseController::class, 'myProgress'])->name('quran-live.my-progress');
    Route::get('/my-quran-class', [QuranLiveCourseController::class, 'myClass'])->name('quran-live.my-class');


    // --- QURAN LIVE CLASSES ---
    // Admission is a wizard (HasWizardSteps, same session-per-step pattern
    // as the Nikah profile wizard) instead of one long single-page form.
    Route::get('/quran-live/{course}/admission', [QuranLiveCourseController::class, 'admissionStart'])->name('quran-live.admission');
    Route::get('/quran-live/{course}/admission/step/{step}', [QuranLiveCourseController::class, 'admissionShowStep'])->name('quran-live.admission.step');
    Route::post('/quran-live/{course}/admission/step/{step}', [QuranLiveCourseController::class, 'admissionSaveStep'])->name('quran-live.admission.step.save');
    Route::get('/quran-live/{course}/admission/review', [QuranLiveCourseController::class, 'admissionReview'])->name('quran-live.admission.review');
    Route::post('/quran-live/{course}/admission/finalize', [QuranLiveCourseController::class, 'admissionFinalize'])->middleware('throttle:5,1')->name('quran-live.admission.finalize');
    Route::get('/quran-live/{course}/subscribe/{admission}', [QuranLiveCourseController::class, 'subscribe'])->name('quran-live.subscribe');
    Route::post('/quran-live/{course}/subscribe/{admission}', [QuranLiveCourseController::class, 'storeSubscription'])->name('quran-live.subscribe.store');
    Route::get('/quran-subscriptions/{subscription}/screenshot', [QuranSubscriptionFileController::class, 'show'])->name('quran-subscription.screenshot');
    Route::post('/quran-admissions/{admission}/reply', [QuranLiveCourseController::class, 'reply'])->name('quran-live.admission.reply');
    
    // --- DONATIONS (auth extras) ---
    Route::get('/my-donations', [DonationController::class, 'myDonations'])->name('donate.my');
    Route::get('/donation-screenshot/{donation}', [DonationController::class, 'screenshot'])->name('donation.screenshot');
    Route::get('/thank-you', fn() => view('thank-you'))->name('thank-you');

    // --- FAMILY COUNSELING BOOKING ---
    Route::get('/support/book', [CounselingBookingController::class, 'start'])->name('counseling.book.start');
    Route::get('/support/book/step/{step}', [CounselingBookingController::class, 'showStep'])->name('counseling.book.step');
    Route::post('/support/book/step/{step}', [CounselingBookingController::class, 'saveStep'])->name('counseling.book.step.save');
    Route::get('/support/book/review', [CounselingBookingController::class, 'review'])->name('counseling.book.review');
    Route::post('/support/book/finalize', [CounselingBookingController::class, 'finalize'])->middleware('throttle:5,60')->name('counseling.book.finalize');
    Route::get('/support/bookings', [CounselingBookingController::class, 'index'])->name('counseling.bookings.index');
    Route::get('/support/bookings/{booking}', [CounselingBookingController::class, 'show'])->name('counseling.bookings.show');
    Route::post('/support/bookings/{booking}/cancel', [CounselingBookingController::class, 'cancel'])->name('counseling.bookings.cancel');
    Route::post('/support/bookings/{booking}/reply', [CounselingBookingController::class, 'reply'])->name('counseling.bookings.reply');
    Route::post('/support/bookings/{booking}/rate', [CounselingBookingController::class, 'rate'])->name('counseling.bookings.rate');
});

// ============================================================
// ADMIN ROUTES
// ============================================================

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {

    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/search', \App\Http\Controllers\Admin\GlobalSearchController::class)->middleware('admin.only')->name('search');
    // User Management, Settings, and Maintenance — always admin-role-only
    // (see PermissionCatalog's docblock). The general 'admin' middleware
    // above lets in any staff role holding even one narrow permission (e.g.
    // wall.view), so these need the stricter 'admin.only' on top of it —
    // role assignment, live app config, and destructive maintenance actions
    // are not "can this staff member moderate content" style decisions.
    Route::middleware('admin.only')->group(function () {
        // Levels plan: how engagement is doing (DAU, return rates, posts ...).
        Route::get('engagement', fn () => view('admin.engagement.index', ['s' => \App\Services\EngagementStats::summary()]))->name('engagement');
        // Badges from the Sallaamti administration (levels plan).
        Route::get('badges', [\App\Http\Controllers\Admin\MemberBadgeController::class, 'index'])->name('badges.index');
        Route::post('badges', [\App\Http\Controllers\Admin\MemberBadgeController::class, 'store'])->name('badges.store');
        Route::delete('badges/{badge}', [\App\Http\Controllers\Admin\MemberBadgeController::class, 'destroy'])->whereNumber('badge')->name('badges.destroy');
        Route::get('users', [UserManagementController::class, 'index'])->name('users.index');
        // Must be registered before users/{user} below — otherwise Laravel's
        // implicit route-model binding swallows this as {user}="broadcast"
        // (confirmed via router match test) and 404s.
        Route::get('users/broadcast', [BulkMessageController::class, 'create'])->name('users.broadcast');
        Route::get('users/{user}', [UserManagementController::class, 'show'])->name('users.show');
        Route::put('users/{user}/details', [UserManagementController::class, 'updateDetails'])->name('users.update-details');
        Route::post('users/{user}/send-password-reset', [UserManagementController::class, 'sendPasswordReset'])->name('users.send-password-reset');
        // Super Admin only — see UserManagementController::setPassword()'s
        // own docblock for why this exists alongside the email-link flow
        // above.
        Route::put('users/{user}/set-password', [UserManagementController::class, 'setPassword'])->name('users.set-password');
        Route::put('users/{user}/role', [UserManagementController::class, 'updateRole'])->name('users.role');
        Route::put('users/{user}/toggle-active', [UserManagementController::class, 'toggleActive'])->name('users.toggle-active');
        Route::delete('users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');
        Route::get('users/{user}/nikah-profile/create', [AdminNikahProfileWizardController::class, 'startForUser'])->name('users.nikah-profile.create');
        Route::get('users/roles/manage', [UserManagementController::class, 'roles'])->name('users.roles');
        Route::post('users/roles', [UserManagementController::class, 'storeRole'])->name('users.roles.store');
        Route::post('users/roles/{role}/permissions', [UserManagementController::class, 'updatePermissions'])->name('users.roles.permissions');

        Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('settings/demo-nikah-profiles/generate', [SettingsController::class, 'generateDemoNikahProfiles'])->name('settings.demo-nikah.generate');
        Route::post('settings/demo-nikah-profiles/remove', [SettingsController::class, 'removeDemoNikahProfiles'])->name('settings.demo-nikah.remove');
        Route::get('maintenance', [SystemMaintenanceController::class, 'index'])->name('maintenance.index');
        Route::post('maintenance/optimize-database', [SystemMaintenanceController::class, 'optimizeDatabase'])->name('maintenance.optimize-database');
        Route::post('maintenance/optimize-images', [SystemMaintenanceController::class, 'optimizeImages'])->name('maintenance.optimize-images');
        Route::post('maintenance/clear-logs', [SystemMaintenanceController::class, 'clearLogs'])->name('maintenance.clear-logs');

        // Bulk messaging (Email / WhatsApp) — uses the same Gmail/WhatsApp
        // credentials as Integrations, and touches every member's contact
        // info at once, so it stays admin-role-only rather than being added
        // to PermissionCatalog.
        Route::post('users/broadcast', [BulkMessageController::class, 'store'])->name('bulk-messages.store');
        Route::get('subscribers/broadcast', [BulkMessageController::class, 'createForSubscribers'])->name('subscribers.broadcast');
        Route::post('subscribers/broadcast', [BulkMessageController::class, 'storeForSubscribers'])->name('bulk-messages.subscribers.store');
        Route::get('bulk-messages', [BulkMessageController::class, 'index'])->name('bulk-messages.index');
        Route::get('bulk-messages/{bulkMessage}', [BulkMessageController::class, 'show'])->name('bulk-messages.show');
    });

    Route::post('banners/reorder', [BannerController::class, 'reorder'])->name('banners.reorder');
    Route::post('banners/{banner}/toggle', [BannerController::class, 'toggle'])->name('banners.toggle');
    // An old /show link opens the edit page instead of an error (audit B1)
    Route::get('banners/{banner}', fn ($banner) => redirect()->route('admin.banners.edit', $banner))->whereNumber('banner');
    Route::get('testimonials/{testimonial}', fn ($testimonial) => redirect()->route('admin.testimonials.edit', $testimonial))->whereNumber('testimonial');
    Route::resource('banners', BannerController::class)->except(['show']);
    Route::resource('testimonials', TestimonialController::class)->except(['show']);
    Route::post('testimonials/{testimonial}/toggle', [TestimonialController::class, 'toggle'])->name('testimonials.toggle');
    Route::post('testimonials/{testimonial}/approve', [TestimonialController::class, 'approve'])->name('testimonials.approve');
    Route::post('testimonials/{testimonial}/reject', [TestimonialController::class, 'reject'])->name('testimonials.reject');
    Route::resource('team-members', TeamMemberController::class)->except(['show']);
    Route::post('team-members/{team_member}/toggle', [TeamMemberController::class, 'toggle'])->name('team-members.toggle');

    Route::resource('faqs', \App\Http\Controllers\Admin\FaqAdminController::class)->except(['show']);

    Route::resource('daily-content', DailyContentController::class)->except(['show']);
    // Trends & Challenges admin (owner, 14 Dec 2026).
    Route::resource('challenges', \App\Http\Controllers\Admin\ChallengeController::class)
        ->middlewareFor(['index', 'show'], 'can:challenges.view')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'can:challenges.manage')
        ->middlewareFor(['destroy'], 'can:challenges.delete');
    Route::post('challenges/{challenge}/toggle', [\App\Http\Controllers\Admin\ChallengeController::class, 'toggle'])->name('challenges.toggle')->middleware('can:challenges.manage');
    Route::post('daily-content/{daily_content}/toggle', [DailyContentController::class, 'toggle'])->name('daily-content.toggle');
    // First-wave granular-permission resource (see App\Support\PermissionCatalog)
    // — view/manage/delete split per method; the 'admin' role bypasses all
    // of this via Gate::before regardless.
    Route::resource('community-posts', CommunityPostController::class)->except(['show'])
        ->middlewareFor(['index'], 'can:community-posts.view')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'can:community-posts.manage')
        ->middlewareFor(['destroy'], 'can:community-posts.delete');
    Route::post('community-posts/{community_post}/toggle', [CommunityPostController::class, 'toggle'])->name('community-posts.toggle')->middleware('can:community-posts.manage');
    Route::post('community-posts/{community_post}/pin', [CommunityPostController::class, 'togglePin'])->name('community-posts.pin')->middleware('can:community-posts.manage');
    Route::get('community-posts/{community_post}/poll-results', [CommunityPostController::class, 'pollResults'])->name('community-posts.poll-results')->middleware('can:community-posts.view');

    // Bulk import old photos/videos, then a daily scheduled batch drains
    // the queue automatically (see routes/console.php and
    // PublishScheduledCommunityPosts).
    Route::get('community-posts-bulk-upload', [CommunityPostController::class, 'bulkUpload'])->name('community-posts.bulk-upload')->middleware('can:community-posts.manage');
    Route::post('community-posts-bulk-upload', [CommunityPostController::class, 'bulkStore'])->name('community-posts.bulk-store')->middleware('can:community-posts.manage');
    Route::get('community-posts-queue', [CommunityPostController::class, 'queue'])->name('community-posts.queue')->middleware('can:community-posts.view');
    Route::post('community-posts-queue/reorder', [CommunityPostController::class, 'queueReorder'])->name('community-posts.queue.reorder')->middleware('can:community-posts.manage');
    Route::post('community-posts/{community_post}/publish-now', [CommunityPostController::class, 'queuePublishNow'])->name('community-posts.publish-now')->middleware('can:community-posts.manage');

    // Social media auto-posting — connect accounts + review/retry deliveries.
    // Live API credentials, so this whole block is admin-role-only (see the
    // Users/Settings/Maintenance group above for why).
    Route::middleware('admin.only')->group(function () {
        Route::get('integrations', [SocialIntegrationController::class, 'index'])->name('integrations.index');
        Route::post('integrations/settings', [SocialIntegrationController::class, 'updateSettings'])->name('integrations.settings.update');
        // Throttled: these hit external OAuth/API endpoints on every call, and an
        // automated loop against them risks the app's API keys getting rate
        // limited or banned by the platform, not just wasted local work.
        Route::middleware('throttle:20,1')->group(function () {
            Route::get('integrations/{platform}/connect', [SocialIntegrationController::class, 'connect'])->name('integrations.connect');
            Route::get('integrations/{platform}/callback', [SocialIntegrationController::class, 'callback'])->name('integrations.callback');
            Route::post('integrations/{account}/disconnect', [SocialIntegrationController::class, 'disconnect'])->name('integrations.disconnect');
            Route::post('social-dispatches/{dispatch}/retry', [SocialIntegrationController::class, 'retryDispatch'])->name('social-dispatches.retry');
            // WhatsApp Business — manual credential form, not an OAuth redirect
            // (see SocialIntegrationController::connectWhatsapp()), so it needs
            // its own POST route rather than the generic {platform}/connect GET.
            Route::post('integrations/whatsapp/connect', [SocialIntegrationController::class, 'connectWhatsapp'])->name('integrations.whatsapp.connect');
        });
    });

    // Certificates (admin-issued) — 'admin.only', not in PermissionCatalog;
    // issuing an arbitrary certificate isn't a "delegate to one narrow
    // staff role" style action (security audit finding, see the Courses
    // block above for the same reasoning).
    Route::middleware('admin.only')->group(function () {
        Route::get('certificates', [CertificateAdminController::class, 'index'])->name('certificates.index');
        Route::get('certificates/create', [CertificateAdminController::class, 'create'])->name('certificates.create');
        Route::post('certificates', [CertificateAdminController::class, 'store'])->name('certificates.store');
        Route::delete('certificates/{certificate}', [CertificateAdminController::class, 'destroy'])->name('certificates.destroy');
        // A course-completion certificate request (see LearningController::
        // generateCertificate/CertificateController::generate) lands here
        // pending — admin decides before a real certificate_number exists.
        Route::post('certificates/{certificate}/approve', [CertificateAdminController::class, 'approve'])->name('certificates.approve');
        // Digital Skills certificate fee proofs (owner, 25 Dec 2026).
        Route::get('course-fees', [\App\Http\Controllers\Admin\CourseFeeAdminController::class, 'index'])->name('course-fees.index');
        Route::get('course-fees/{payment}/screenshot', [\App\Http\Controllers\Admin\CourseFeeAdminController::class, 'screenshot'])->name('course-fees.screenshot');
        Route::post('course-fees/{payment}/confirm', [\App\Http\Controllers\Admin\CourseFeeAdminController::class, 'confirm'])->name('course-fees.confirm');
        Route::post('course-fees/{payment}/reject', [\App\Http\Controllers\Admin\CourseFeeAdminController::class, 'reject'])->name('course-fees.reject');
        Route::post('certificates/{certificate}/reject', [CertificateAdminController::class, 'reject'])->name('certificates.reject');
    });

    // Nikah Management — GET routes need nikah.view, mutating POST routes
    // need nikah.manage, the one DELETE needs nikah.delete (see
    // App\Support\PermissionCatalog; 'admin' role bypasses all of this).
    Route::middleware('can:nikah.view')->group(function () {
        Route::get('/nikah-profiles', [NikahVerificationController::class, 'directory'])->name('nikah.profiles');
        Route::get('/nikah-verifications', [NikahVerificationController::class, 'index'])->name('nikah.verifications');
        Route::get('/nikah-verifications/{profile}', [NikahVerificationController::class, 'show'])->name('nikah.show');
        Route::get('/nikah-guardian-group/{contact}', [NikahVerificationController::class, 'guardianGroup'])->name('nikah.guardian-group')->where('contact', '.*');
        Route::get('/nikah-payments', [NikahPaymentAdminController::class, 'index'])->name('nikah.payments');
        Route::get('nikah-reports', [NikahSafetyController::class, 'adminReports'])->name('nikah.reports');
        // Owner, 1 Jan 2027: interests that didn't meet the receiver's requirements (App\Support\NikahInterestReports).
        Route::get('nikah-interest-reports', [\App\Http\Controllers\Admin\NikahInterestReportController::class, 'index'])->name('nikah.interest-reports');
        Route::get('nikah-reports/{report}/conversation', [NikahSafetyController::class, 'reportConversation'])->name('nikah.reports.conversation');
        Route::get('leads/message-reports', [\App\Http\Controllers\Admin\LeadMessageReportController::class, 'index'])->name('leads.message-reports.index');
        Route::get('leads/message-reports/{report}/conversation', [\App\Http\Controllers\Admin\LeadMessageReportController::class, 'conversation'])->name('leads.message-reports.conversation');
    });
    Route::delete('/nikah-verifications/{profile}', [NikahVerificationController::class, 'destroy'])->name('nikah.destroy')->middleware('can:nikah.delete');
    // Narrower than nikah.manage below — gated inside the controller via
    // nikah.manage OR nikah.create-profile, so matchmaker can help a walk-in
    // create an account without also unlocking approve/reject/payments/etc.
    // A step wizard (HasWizardSteps, same session-per-step pattern as the
    // member-facing Nikah wizard) rather than one long single-page form.
    Route::get('/nikah-profiles/create', [AdminNikahProfileWizardController::class, 'start'])->name('nikah.profiles.create');
    Route::get('/nikah-profiles/create/step/{step}', [AdminNikahProfileWizardController::class, 'showStep'])->name('nikah.profiles.create.step');
    Route::post('/nikah-profiles/create/step/{step}', [AdminNikahProfileWizardController::class, 'saveStep'])->name('nikah.profiles.create.step.save');
    Route::get('/nikah-profiles/create/review', [AdminNikahProfileWizardController::class, 'review'])->name('nikah.profiles.create.review');
    Route::post('/nikah-profiles/create/finalize', [AdminNikahProfileWizardController::class, 'finalize'])->name('nikah.profiles.create.finalize');
    // Admin-only preview affordance — see skipStep()'s docblock.
    Route::post('/nikah-profiles/create/step/{step}/skip', [AdminNikahProfileWizardController::class, 'skipStep'])->name('nikah.profiles.create.step.skip');

    // Lean matchmaker-assist CRM — see LeadController's class docblock for
    // scope. Gated inside the controller the same way as the walk-in
    // wizard above (nikah.manage OR nikah.create-profile), not admin.only,
    // so a matchmaker can run their own leads without the full admin role.
    // These two GET routes must stay ahead of the resource() call below —
    // same reason leads/message-reports does above — or Route::resource's
    // own GET /leads/{lead} (show) would swallow them first.
    // Owner, 29 Dec 2026: leads sharing a number / email, merged by the admin (App\Support\LeadDuplicates).
    Route::get('/leads/duplicates', [\App\Http\Controllers\Admin\LeadDuplicateController::class, 'index'])->middleware('admin.only')->name('leads.duplicates.index');
    Route::post('/leads/duplicates/merge', [\App\Http\Controllers\Admin\LeadDuplicateController::class, 'merge'])->middleware('admin.only')->name('leads.duplicates.merge');
    // Owner, 30 Dec 2026: No WhatsApp leads (closed too) given to a new CR / NC (App\Support\NoWhatsappQueue).
    Route::get('/leads/no-whatsapp', [\App\Http\Controllers\Admin\NoWhatsappQueueController::class, 'index'])->name('leads.no-whatsapp.index');
    Route::post('/leads/no-whatsapp/assign', [\App\Http\Controllers\Admin\NoWhatsappQueueController::class, 'assign'])->name('leads.no-whatsapp.assign');
    Route::get('/leads/counselors-for-assignment',[\App\Http\Controllers\Admin\LeadController::class, 'counselorsForAssignment'])->name('leads.counselors-for-assignment');
    // Owner, 25 Dec 2026: counselors ask, the admin approves closing a lead (App\Support\LeadGuard).
    Route::get('/leads/close-requests', [\App\Http\Controllers\Admin\LeadCloseRequestController::class, 'index'])->name('leads.close-requests.index');
    Route::post('/leads/close-requests/{closeRequest}/approve', [\App\Http\Controllers\Admin\LeadCloseRequestController::class, 'approve'])->name('leads.close-requests.approve');
    Route::post('/leads/close-requests/{closeRequest}/reject', [\App\Http\Controllers\Admin\LeadCloseRequestController::class, 'reject'])->name('leads.close-requests.reject');
    Route::post('/leads/reopen-requests/{reopenRequest}/approve', [\App\Http\Controllers\Admin\LeadCloseRequestController::class, 'approveReopen'])->name('leads.reopen-requests.approve');
    Route::post('/leads/reopen-requests/{reopenRequest}/reject', [\App\Http\Controllers\Admin\LeadCloseRequestController::class, 'rejectReopen'])->name('leads.reopen-requests.reject');
    Route::get('/leads/counselor-changes', [\App\Http\Controllers\Admin\CounselorChangeRequestController::class, 'index'])->name('leads.counselor-changes.index');
    Route::post('/leads/counselor-changes/{changeRequest}/approve', [\App\Http\Controllers\Admin\CounselorChangeRequestController::class, 'approve'])->name('leads.counselor-changes.approve');
    Route::post('/leads/counselor-changes/{changeRequest}/reject', [\App\Http\Controllers\Admin\CounselorChangeRequestController::class, 'reject'])->name('leads.counselor-changes.reject');
    // NC attendance (owner, 28 Dec 2026, Hissa 1): admin role only.
    Route::middleware('admin.only')->prefix('nc-attendance')->name('nc-attendance.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\NcAttendanceController::class, 'index'])->name('index');
        Route::post('/rules', [\App\Http\Controllers\Admin\NcAttendanceController::class, 'updateRules'])->name('rules');
        Route::post('/{user}/override', [\App\Http\Controllers\Admin\NcAttendanceController::class, 'override'])->name('override');
        Route::post('/{user}/profile', [\App\Http\Controllers\Admin\NcAttendanceController::class, 'updateProfile'])->name('profile');
        Route::post('/{user}/allow-outside', [\App\Http\Controllers\Admin\NcAttendanceController::class, 'allowOutside'])->name('allow-outside');
    });
    Route::get('/leads/by-counselor', [\App\Http\Controllers\Admin\LeadController::class, 'byCounselorReport'])->name('leads.by-counselor');
    Route::resource('leads', \App\Http\Controllers\Admin\LeadController::class)->except(['edit']);
    Route::post('/leads/bulk-assign', [\App\Http\Controllers\Admin\LeadController::class, 'bulkAssign'])->name('leads.bulk-assign');
    Route::post('/leads/{lead}/convert', [\App\Http\Controllers\Admin\LeadController::class, 'convert'])->name('leads.convert');
    Route::post('/leads/{lead}/contact', [\App\Http\Controllers\Admin\LeadController::class, 'contactAction'])->middleware('throttle:60,1')->name('leads.contact');
    Route::post('/leads/{lead}/link-profile', [\App\Http\Controllers\Admin\LeadController::class, 'linkProfile'])->name('leads.link-profile');
    // Owner, 30 Dec 2026: give the lead back to someone who held it (App\Support\LeadHolders).
    Route::post('/leads/{lead}/assign-back', [\App\Http\Controllers\Admin\LeadController::class, 'assignBack'])->name('leads.assign-back');
    Route::post('/leads/{lead}/shortlist', [\App\Http\Controllers\Admin\LeadController::class, 'addToShortlist'])->name('leads.shortlist.add');
    Route::post('/leads/{lead}/shortlist/{item}/sent', [\App\Http\Controllers\Admin\LeadController::class, 'markShortlistSent'])->name('leads.shortlist.sent');
    Route::delete('/leads/{lead}/shortlist/{item}', [\App\Http\Controllers\Admin\LeadController::class, 'removeFromShortlist'])->name('leads.shortlist.remove');
    Route::post('/leads/{lead}/set-password', [\App\Http\Controllers\Admin\LeadController::class, 'setLoginPassword'])->name('leads.set-password');
    Route::post('/leads/{lead}/package-payment/confirm', [\App\Http\Controllers\Admin\LeadController::class, 'confirmPackagePayment'])->name('leads.package-payment.confirm');
    Route::post('/leads/{lead}/package-payment/reject', [\App\Http\Controllers\Admin\LeadController::class, 'rejectPackagePayment'])->name('leads.package-payment.reject');
    Route::get('/leads/{lead}/file/{type}', [\App\Http\Controllers\Admin\LeadController::class, 'file'])->name('leads.file');
    Route::middleware('admin.only')->group(function () {
        Route::get('/nikah-contact-requests', [NikahVerificationController::class, 'contactRequests'])->name('nikah.contact-requests');
        Route::post('/nikah-contact-requests/{contactRequest}/approve', [NikahVerificationController::class, 'approveContactRequest'])->name('nikah.contact-requests.approve');
        Route::post('/nikah-contact-requests/{contactRequest}/deny', [NikahVerificationController::class, 'denyContactRequest'])->name('nikah.contact-requests.deny');

        // Package pricing/limits are business policy, not staff moderation —
        // kept admin-only rather than PermissionCatalog-gated.
        Route::resource('nikah-packages', \App\Http\Controllers\Admin\NikahPackageController::class)->except(['show']);
    });
    Route::middleware('can:nikah.manage')->group(function () {
        Route::post('/nikah-verifications/{profile}/contact', [NikahVerificationController::class, 'contact'])->name('nikah.contact');
        Route::post('/nikah-verifications/bulk-approve', [NikahVerificationController::class, 'bulkApprove'])->name('nikah.verifications.bulk-approve');
        Route::post('/nikah-verifications/{profile}/approve', [NikahVerificationController::class, 'approve'])->name('nikah.approve');
        Route::post('/nikah-verifications/{profile}/reject', [NikahVerificationController::class, 'reject'])->name('nikah.reject');
        Route::post('/nikah-verifications/{profile}/verify-guardian', [NikahVerificationController::class, 'verifyGuardian'])->name('nikah.verify-guardian');
        Route::post('/nikah-verifications/{profile}/remind', [NikahVerificationController::class, 'sendReminder'])->name('nikah.remind');
        Route::post('/nikah-verifications/bulk-remind', [NikahVerificationController::class, 'bulkRemind'])->name('nikah.verifications.bulk-remind');
        Route::post('/nikah-verifications/{profile}/notes', [NikahVerificationController::class, 'addNote'])->name('nikah.notes.store');
        Route::post('/nikah-verifications/{profile}/share', [NikahVerificationController::class, 'recordShare'])->name('nikah.share');
        Route::post('/nikah-verifications/{profile}/share-to-social', [NikahVerificationController::class, 'shareToSocial'])->name('nikah.share-to-social');
        Route::put('/nikah-verifications/{profile}/toggle-active', [NikahVerificationController::class, 'toggleActive'])->name('nikah.toggle-active');
        Route::get('/nikah-verifications/{profile}/edit', [NikahVerificationController::class, 'edit'])->name('nikah.edit');
        Route::put('/nikah-verifications/{profile}', [NikahVerificationController::class, 'update'])->name('nikah.update');
        Route::post('/nikah-verifications/{profile}/unsuspend', [NikahSafetyController::class, 'unsuspendProfile'])->name('nikah.unsuspend');
        Route::post('/nikah-payments/bulk-confirm', [NikahPaymentAdminController::class, 'bulkConfirm'])->name('nikah.payments.bulk-confirm');
        Route::post('/nikah-payments/{profile}/confirm', [NikahPaymentAdminController::class, 'confirm'])->name('nikah.payments.confirm');
        Route::post('/nikah-payments/{profile}/confirm-verify', [NikahPaymentAdminController::class, 'confirmAndVerify'])->name('nikah.payments.confirm-verify');
        Route::post('/nikah-payments/{profile}/record-offline', [NikahPaymentAdminController::class, 'recordOffline'])->name('nikah.payments.record-offline');
        Route::post('/nikah-payments/{profile}/reject', [NikahPaymentAdminController::class, 'reject'])->name('nikah.payments.reject');
        Route::post('/nikah-payments/{profile}/waive', [NikahPaymentAdminController::class, 'waive'])->name('nikah.payments.waive');
        Route::post('nikah-reports/{report}/dismiss', [NikahSafetyController::class, 'dismissReport'])->name('nikah.reports.dismiss');
        Route::post('nikah-reports/{report}/suspend', [NikahSafetyController::class, 'suspendReportedProfile'])->name('nikah.reports.suspend');
        Route::post('nikah-interest-reports/{profile}/unblock', [\App\Http\Controllers\Admin\NikahInterestReportController::class, 'unblock'])->name('nikah.interest-reports.unblock');
        Route::post('leads/message-reports/{report}/dismiss', [\App\Http\Controllers\Admin\LeadMessageReportController::class, 'dismiss'])->name('leads.message-reports.dismiss');
    });

    // Quran Courses Management + Quran Live Classes Management — not in
    // PermissionCatalog (nothing here is a "delegate to one narrow staff
    // role" style resource), so — like Users/Settings/Maintenance and
    // Integrations above — this needs 'admin.only' on top of the general
    // 'admin' gate. Security audit finding: the general 'admin' middleware
    // admits anyone holding even one unrelated narrow permission (e.g.
    // volunteers.view), which without this wrapper could reach course
    // content management and Quran Live payment confirmation.
    Route::middleware('admin.only')->group(function () {
        Route::resource('courses', CourseAdminController::class);
        Route::post('courses/{course}/go-live', [CourseAdminController::class, 'goLive'])->name('courses.go-live');
        Route::post('courses/{course}/take-offline', [CourseAdminController::class, 'takeOffline'])->name('courses.take-offline');
        Route::get('courses/{course}/lessons/create', [CourseAdminController::class, 'createLesson'])->name('courses.lessons.create');
        Route::post('courses/{course}/lessons', [CourseAdminController::class, 'storeLesson'])->name('courses.lessons.store');
        Route::get('lessons/{lesson}/edit', [CourseAdminController::class, 'editLesson'])->name('lessons.edit');
        Route::put('lessons/{lesson}', [CourseAdminController::class, 'updateLesson'])->name('lessons.update');
        Route::delete('lessons/{lesson}', [CourseAdminController::class, 'destroyLesson'])->name('lessons.destroy');
        Route::get('courses/{course}/quiz', [QuizAdminController::class, 'edit'])->name('courses.quiz.edit');
        Route::post('courses/{course}/quiz', [QuizAdminController::class, 'store'])->name('courses.quiz.store');
        Route::post('quizzes/{quiz}/questions', [QuizAdminController::class, 'storeQuestion'])->name('quiz.questions.store');
        Route::put('quiz-questions/{question}', [QuizAdminController::class, 'updateQuestion'])->name('quiz.questions.update');
        Route::delete('quiz-questions/{question}', [QuizAdminController::class, 'destroyQuestion'])->name('quiz.questions.destroy');
        Route::get('lessons/{lesson}/quiz', [QuizAdminController::class, 'editLessonQuiz'])->name('lessons.quiz.edit');
        Route::post('lessons/{lesson}/quiz', [QuizAdminController::class, 'storeLessonQuiz'])->name('lessons.quiz.store');

        Route::get('quran-live-courses/{quran_live_course}', fn ($c) => redirect()->route('admin.quran-live-courses.edit', $c))->whereNumber('quran_live_course');
        Route::resource('quran-live-courses', QuranLiveCourseAdminController::class)->except(['show']);
        Route::get('quran-live-courses/{quranLiveCourse}/subscriptions', [QuranLiveCourseAdminController::class, 'subscriptions'])->name('quran-live-courses.subscriptions');
        Route::post('quran-subscriptions/{subscription}/confirm', [QuranLiveCourseAdminController::class, 'confirmPayment'])->name('quran-subscriptions.confirm');
        Route::post('quran-subscriptions/{subscription}/reject', [QuranLiveCourseAdminController::class, 'rejectPayment'])->name('quran-subscriptions.reject');
        Route::get('quran-live-courses/{course}/groups', [QuranClassGroupAdminController::class, 'index'])->name('quran-live-courses.groups.index');
        Route::get('quran-live-courses/{course}/groups/create', [QuranClassGroupAdminController::class, 'create'])->name('quran-live-courses.groups.create');
        Route::post('quran-live-courses/{course}/groups', [QuranClassGroupAdminController::class, 'store'])->name('quran-live-courses.groups.store');
        Route::get('quran-class-groups/{group}/edit', [QuranClassGroupAdminController::class, 'edit'])->name('quran-class-groups.edit');
        Route::put('quran-class-groups/{group}', [QuranClassGroupAdminController::class, 'update'])->name('quran-class-groups.update');
        Route::delete('quran-class-groups/{group}', [QuranClassGroupAdminController::class, 'destroyGroup'])->name('quran-class-groups.destroy');
        Route::get('quran-admissions', [QuranClassGroupAdminController::class, 'admissions'])->name('quran-admissions.index');
        Route::post('quran-admissions/{admission}/assign', [QuranClassGroupAdminController::class, 'assignToGroup'])->name('quran-admissions.assign');
        Route::post('quran-admissions/{admission}/reject', [QuranClassGroupAdminController::class, 'rejectAdmission'])->name('quran-admissions.reject');
        Route::post('quran-group-students/{student}/status', [QuranClassGroupAdminController::class, 'updateStudentStatus'])->name('quran-group-students.status');
    });
    // Volunteer Management (permission-gated, see App\Support\PermissionCatalog)
    Route::get('volunteers', [VolunteerAdminController::class, 'index'])->name('volunteers.index')->middleware('can:volunteers.view');
    Route::post('volunteers/{volunteer}/approve', [VolunteerAdminController::class, 'approve'])->name('volunteers.approve')->middleware('can:volunteers.manage');
    Route::post('volunteers/{volunteer}/reject', [VolunteerAdminController::class, 'reject'])->name('volunteers.reject')->middleware('can:volunteers.manage');
    Route::delete('volunteers/{volunteer}', [VolunteerAdminController::class, 'destroy'])->name('volunteers.destroy')->middleware('can:volunteers.delete');

    // Nikah Counselor applications (permission-gated, see App\Support\PermissionCatalog) — project_matchmaker_hiring_document
    Route::get('matchmaker-applications', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'index'])->name('matchmaker-applications.index')->middleware('can:matchmaker-applications.view');
    Route::get('matchmaker-applications/{matchmakerApplication}', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'show'])->name('matchmaker-applications.show')->middleware('can:matchmaker-applications.view');
    Route::post('matchmaker-applications/{matchmakerApplication}/status', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'updateStatus'])->name('matchmaker-applications.status')->middleware('can:matchmaker-applications.manage');
    Route::post('matchmaker-applications/{matchmakerApplication}/level', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'updateLevel'])->name('matchmaker-applications.level')->middleware('can:matchmaker-applications.manage');
    Route::post('matchmaker-applications/{matchmakerApplication}/reject', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'reject'])->name('matchmaker-applications.reject')->middleware('can:matchmaker-applications.manage');
    Route::post('matchmaker-applications/{matchmakerApplication}/set-password', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'setPassword'])->name('matchmaker-applications.set-password')->middleware('can:matchmaker-applications.manage');
    Route::post('matchmaker-applications/{matchmakerApplication}/withdraw', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'withdraw'])->name('matchmaker-applications.withdraw')->middleware('can:matchmaker-applications.manage');
    Route::post('matchmaker-applications/{matchmakerApplication}/reactivate', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'reactivate'])->name('matchmaker-applications.reactivate')->middleware('can:matchmaker-applications.manage');
    Route::post('matchmaker-applications/{matchmakerApplication}/deactivate-counselor', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'deactivateCounselor'])->name('matchmaker-applications.deactivate-counselor')->middleware('can:matchmaker-applications.manage');
    Route::post('matchmaker-applications/{matchmakerApplication}/reactivate-counselor', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'reactivateCounselor'])->name('matchmaker-applications.reactivate-counselor')->middleware('can:matchmaker-applications.manage');
    Route::delete('matchmaker-applications/{matchmakerApplication}', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'destroy'])->name('matchmaker-applications.destroy')->middleware('can:matchmaker-applications.manage');
    Route::post('matchmaker-applications/{matchmakerApplication}/card-dispatched', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'markCardDispatched'])->name('matchmaker-applications.card-dispatched')->middleware('can:matchmaker-applications.manage');
    Route::get('matchmaker-applications/{matchmakerApplication}/file/{type}', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'file'])->name('matchmaker-applications.file')->middleware('can:matchmaker-applications.view');
    Route::post('matchmaker-applications/{matchmakerApplication}/agreement-link', [\App\Http\Controllers\Admin\MatchmakerApplicationController::class, 'sendAgreementLink'])->name('matchmaker-applications.agreement-link')->middleware('can:matchmaker-applications.manage');

    // Probation proposal-batch approvals (trainee-access addendum, 15/16 Nov 2026)
    Route::get('proposal-batches', [\App\Http\Controllers\Admin\ProposalBatchApprovalController::class, 'index'])->name('proposal-batches.index')->middleware('can:probation-batches.manage');
    Route::post('proposal-batches/{batch}/approve', [\App\Http\Controllers\Admin\ProposalBatchApprovalController::class, 'approve'])->name('proposal-batches.approve')->middleware('can:probation-batches.manage');
    Route::post('proposal-batches/{batch}/reject', [\App\Http\Controllers\Admin\ProposalBatchApprovalController::class, 'reject'])->name('proposal-batches.reject')->middleware('can:probation-batches.manage');

    // Static reference/training material — deliberately open to anyone who
    // can reach the admin panel at all (no extra can: gate), since the more
    // staff who can pull this up to train someone, the better. No sensitive
    // data of its own, just documentation.
    Route::view('nikah-counselor-training', 'admin.nikah-counselor-training')->name('nikah-counselor-training');

    // Matchmaker commission engine & ledger (permission-gated, see App\Support\PermissionCatalog)
    Route::get('commissions/rules', [\App\Http\Controllers\Admin\CommissionController::class, 'rules'])->name('commissions.rules')->middleware('can:commissions.view');
    Route::post('commissions/rules/{commissionRule}', [\App\Http\Controllers\Admin\CommissionController::class, 'updateRule'])->name('commissions.rules.update')->middleware('can:commissions.manage');
    Route::get('commissions/ledger', [\App\Http\Controllers\Admin\CommissionController::class, 'ledger'])->name('commissions.ledger')->middleware('can:commissions.view');
    Route::post('commissions/ledger/{entry}/approve', [\App\Http\Controllers\Admin\CommissionController::class, 'approve'])->name('commissions.approve')->middleware('can:commissions.manage');
    Route::post('commissions/ledger/{entry}/pay', [\App\Http\Controllers\Admin\CommissionController::class, 'pay'])->name('commissions.pay')->middleware('can:commissions.manage');
    Route::post('commissions/ledger/{entry}/flag', [\App\Http\Controllers\Admin\CommissionController::class, 'flag'])->name('commissions.flag')->middleware('can:commissions.manage');
    Route::post('commissions/ledger/{entry}/unflag', [\App\Http\Controllers\Admin\CommissionController::class, 'unflag'])->name('commissions.unflag')->middleware('can:commissions.manage');
    Route::post('commissions/ledger/{entry}/reclassify', [\App\Http\Controllers\Admin\CommissionController::class, 'reclassify'])->name('commissions.reclassify')->middleware('can:commissions.manage');
    Route::post('commissions/bonus', [\App\Http\Controllers\Admin\CommissionController::class, 'grantBonus'])->name('commissions.bonus')->middleware('can:commissions.manage');
    // Owner, 1 Jan 2027: counselors' withdrawal requests (App\Support\CommissionWithdrawals).
    Route::get('commissions/withdrawals', [\App\Http\Controllers\Admin\CommissionWithdrawalController::class, 'index'])->name('commissions.withdrawals')->middleware('can:commissions.view');
    Route::post('commissions/withdrawals/{withdrawal}/paid', [\App\Http\Controllers\Admin\CommissionWithdrawalController::class, 'paid'])->name('commissions.withdrawals.paid')->middleware('can:commissions.manage');
    Route::post('commissions/withdrawals/{withdrawal}/reject', [\App\Http\Controllers\Admin\CommissionWithdrawalController::class, 'reject'])->name('commissions.withdrawals.reject')->middleware('can:commissions.manage');

    // Sallaamti Wall moderation (permission-gated)
    Route::get('wall', [DuaWallAdminController::class, 'index'])->name('wall.index')->middleware('can:wall.view');
    Route::post('wall/{duaRequest}/approve', [DuaWallAdminController::class, 'approve'])->name('wall.approve')->middleware('can:wall.manage');
    Route::post('wall/{duaRequest}/reject', [DuaWallAdminController::class, 'reject'])->name('wall.reject')->middleware('can:wall.manage');
    // Wall safety (29 Dec 2026, W1 + W2): reports and comments.
    Route::get('wall/reports', [\App\Http\Controllers\Admin\WallModerationController::class, 'reports'])->name('wall.reports')->middleware('can:wall.view');
    Route::post('wall/reports/resolve', [\App\Http\Controllers\Admin\WallModerationController::class, 'resolve'])->name('wall.reports.resolve')->middleware('can:wall.manage');
    Route::post('wall/members/{user}/block', [\App\Http\Controllers\Admin\WallModerationController::class, 'block'])->name('wall.members.block')->middleware('can:wall.manage');
    Route::get('wall/comments', [\App\Http\Controllers\Admin\WallModerationController::class, 'comments'])->name('wall.comments')->middleware('can:wall.view');
    Route::post('wall/comments/{comment}/approve', [\App\Http\Controllers\Admin\WallModerationController::class, 'approveComment'])->name('wall.comments.approve')->middleware('can:wall.manage');
    Route::post('wall/comments/{comment}/hide', [\App\Http\Controllers\Admin\WallModerationController::class, 'hideComment'])->name('wall.comments.hide')->middleware('can:wall.manage');
    Route::delete('wall/comments/{comment}', [\App\Http\Controllers\Admin\WallModerationController::class, 'destroyComment'])->name('wall.comments.destroy')->middleware('can:wall.delete');
    // Must stay above wall/{duaRequest} — Laravel matches routes in
    // registration order, so a literal segment declared after a parameter
    // route at the same position never gets a chance to match.
    Route::delete('wall/bulk-destroy', [DuaWallAdminController::class, 'bulkDestroy'])->name('wall.bulk-destroy')->middleware('can:wall.delete');
    Route::delete('wall/{duaRequest}', [DuaWallAdminController::class, 'destroy'])->name('wall.destroy')->middleware('can:wall.delete');

    // Public Posts moderation (permission-gated, see App\Support\PermissionCatalog)
    Route::get('posts', [\App\Http\Controllers\Admin\PostAdminController::class, 'index'])->name('posts.index')->middleware('can:posts.view');
    Route::post('posts/{post}/approve', [\App\Http\Controllers\Admin\PostAdminController::class, 'approve'])->name('posts.approve')->middleware('can:posts.manage');
    Route::post('posts/{post}/reject', [\App\Http\Controllers\Admin\PostAdminController::class, 'reject'])->name('posts.reject')->middleware('can:posts.manage');
    Route::delete('posts/{post}', [\App\Http\Controllers\Admin\PostAdminController::class, 'destroy'])->name('posts.destroy')->middleware('can:posts.delete');

    // Member Q&A moderation (permission-gated, see App\Support\PermissionCatalog)
    Route::get('questions', [\App\Http\Controllers\Admin\QuestionAdminController::class, 'index'])->name('questions.index')->middleware('can:questions.view');
    Route::post('questions/{question}/answer', [\App\Http\Controllers\Admin\QuestionAdminController::class, 'answer'])->name('questions.answer')->middleware('can:questions.manage');
    Route::post('questions/{question}/link', [\App\Http\Controllers\Admin\QuestionAdminController::class, 'linkToExisting'])->name('questions.link')->middleware('can:questions.manage');
    Route::delete('questions/{question}', [\App\Http\Controllers\Admin\QuestionAdminController::class, 'destroy'])->name('questions.destroy')->middleware('can:questions.delete');

    // Member support messages — a team inbox any admin can see/reply to,
    // deliberately 'admin.only' (not a granular permission) rather than
    // exposed to matchmaker/counselor staff via any permission grant.
    Route::middleware('admin.only')->group(function () {
        Route::get('support-messages', [\App\Http\Controllers\Admin\SupportMessageController::class, 'index'])->name('support-messages.index');
        Route::get('support-messages/{user}', [\App\Http\Controllers\Admin\SupportMessageController::class, 'show'])->name('support-messages.show');
        Route::post('support-messages/{user}/reply', [\App\Http\Controllers\Admin\SupportMessageController::class, 'reply'])->name('support-messages.reply');
    });

    // Donation Management (permission-gated)
    Route::get('donations', [DonationAdminController::class, 'index'])->name('donations.index')->middleware('can:donations.view');
    Route::post('donations/{donation}/confirm', [DonationAdminController::class, 'confirm'])->name('donations.confirm')->middleware('can:donations.manage');
    Route::post('donations/{donation}/reject', [DonationAdminController::class, 'reject'])->name('donations.reject')->middleware('can:donations.manage');
    Route::get('donation-screenshot/{donation}', [DonationAdminController::class, 'screenshot'])->name('admin.donation.screenshot')->middleware('can:donations.view');
    Route::delete('donations/{donation}', [DonationAdminController::class, 'destroy'])->name('donations.destroy')->middleware('can:donations.delete');
    // Funds & expenses (donation transparency)
    Route::get('transparency', [\App\Http\Controllers\Admin\TransparencyAdminController::class, 'index'])->name('transparency.index')->middleware('can:donations.view');
    Route::post('transparency/expenses', [\App\Http\Controllers\Admin\TransparencyAdminController::class, 'storeExpense'])->name('transparency.expenses.store')->middleware('can:donations.manage');
    Route::delete('transparency/expenses/{expense}', [\App\Http\Controllers\Admin\TransparencyAdminController::class, 'destroyExpense'])->name('transparency.expenses.destroy')->middleware('can:donations.manage');
    Route::post('transparency/funds', [\App\Http\Controllers\Admin\TransparencyAdminController::class, 'storeFund'])->name('transparency.funds.store')->middleware('can:donations.manage');
    Route::patch('transparency/funds/{fund}', [\App\Http\Controllers\Admin\TransparencyAdminController::class, 'updateFund'])->name('transparency.funds.update')->middleware('can:donations.manage');

    // Subscribers — 'admin.only'; this is a raw contact-info export/delete
    // surface (email/phone PII), not a delegatable moderation resource
    // (security audit finding).
    Route::middleware('admin.only')->group(function () {
        Route::get('/subscribers', [SubscriberAdminController::class, 'index'])->name('subscribers.index');
        Route::delete('/subscribers/{subscriber}', [SubscriberAdminController::class, 'destroy'])->name('subscribers.destroy');
    });

    // API Console — 'admin.only'; a test call impersonates any chosen
    // member via a real access token, so this is the same privilege
    // category as Subscribers/Localization above.
    Route::middleware('admin.only')->group(function () {
        Route::get('api-console', [\App\Http\Controllers\Admin\ApiConsoleController::class, 'index'])->name('api-console.index');
        Route::post('api-console/test', [\App\Http\Controllers\Admin\ApiConsoleController::class, 'test'])->name('api-console.test');
    });

    // Localization — 'admin.only'; site-wide config, same category as
    // Settings above, not a delegatable resource (security audit finding).
    Route::middleware('admin.only')->group(function () {
        Route::get('languages', [LanguageController::class, 'index'])->name('languages.index');
        Route::post('languages', [LanguageController::class, 'store'])->name('languages.store');
        Route::put('languages/{language}', [LanguageController::class, 'update'])->name('languages.update');
        Route::delete('languages/{language}', [LanguageController::class, 'destroy'])->name('languages.destroy');
        Route::post('languages/{language}/set-default', [LanguageController::class, 'setDefault'])->name('languages.set-default');

        Route::get('translations', [TranslationController::class, 'index'])->name('translations.index');
        Route::post('translations/rescan', [TranslationController::class, 'rescan'])->name('translations.rescan');
        Route::get('translations/fetch/{locale}', [TranslationController::class, 'fetchByLocale'])->name('translations.fetch');
        Route::post('translations', [TranslationController::class, 'store'])->name('translations.store');
        Route::put('translations/{translation}', [TranslationController::class, 'update'])->name('translations.update');
        Route::delete('translations/{translation}', [TranslationController::class, 'destroy'])->name('translations.destroy');
    });

    // Counseling Bookings
    // Counseling Bookings (permission-gated, see App\Support\PermissionCatalog)
    Route::get('counseling-bookings', [CounselingBookingAdminController::class, 'index'])->name('counseling-bookings.index')->middleware('can:counseling.view');
    Route::get('counseling-bookings/{booking}', [CounselingBookingAdminController::class, 'show'])->name('counseling-bookings.show')->middleware('can:counseling.view');
    Route::post('counseling-bookings/{booking}/reassign', [CounselingBookingAdminController::class, 'reassign'])->name('counseling-bookings.reassign')->middleware('can:counseling.manage');
    Route::post('counseling-bookings/{booking}/cancel', [CounselingBookingAdminController::class, 'cancel'])->name('counseling-bookings.cancel')->middleware('can:counseling.delete');
    Route::post('counseling-bookings/{booking}/reply', [CounselingBookingAdminController::class, 'reply'])->name('counseling-bookings.reply')->middleware('can:counseling.manage');
});

// ============================================================
// BLOG MANAGEMENT (admin + manager + blogger)
// ============================================================

Route::middleware(['auth', 'blog.manage'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('blog-posts', BlogPostController::class)->except(['show']);
    Route::patch('blog-posts/{blog_post}/publish', [BlogPostController::class, 'publish'])->name('blog-posts.publish');
    Route::patch('blog-posts/{blog_post}/unpublish', [BlogPostController::class, 'unpublish'])->name('blog-posts.unpublish');
    Route::post('editor-images', [EditorImageController::class, 'store'])->name('editor-images.store');
    // Library uploads (same staff as the blog: admin, manager, blogger)
    Route::resource('library', \App\Http\Controllers\Admin\LibraryItemController::class)->except(['show']);
    Route::patch('library/{library}/toggle', [\App\Http\Controllers\Admin\LibraryItemController::class, 'togglePublish'])->name('library.toggle');
});

// ============================================================
// TEACHER ROUTES
// ============================================================

Route::middleware(['auth', 'teacher'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/courses', [QuranTeacherController::class, 'index'])->name('courses.index');
    Route::get('/courses/{course}', [QuranTeacherController::class, 'show'])->name('courses.show');
    // The daily-link form on teacher/courses/show.blade.php that posted here
    // is unreachable — show() above always redirects to groups.index before
    // that view can render — and the route itself never worked anyway
    // (postDailyLink() type-hints $group, so a {course} route parameter
    // never bound to it and the ownership check always 403'd). Removed
    // rather than fixed: the working, actually-used path is the groups
    // route directly below.
    // Add to teacher group:
    Route::get('/groups', [QuranTeacherController::class, 'groups'])->name('groups.index');
    Route::get('/groups/{group}', [QuranTeacherController::class, 'showGroup'])->name('groups.show');
    Route::post('/groups/{group}/daily-link', [QuranTeacherController::class, 'postDailyLink'])->name('groups.daily-link.store');
    Route::post('/groups/{group}/students/{student}/assessment', [QuranTeacherController::class, 'storeAssessment'])->name('groups.assessment.store');
    Route::post('/groups/{group}/students/{student}/progress-report', [QuranTeacherController::class, 'storeProgressReport'])->name('groups.progress-report.store');
    Route::get('/students', [QuranTeacherController::class, 'students'])->name('students.index');
    Route::get('/students/{student}', [QuranTeacherController::class, 'studentDetail'])->name('students.show');
    Route::post('/students/{student}/message', [QuranTeacherController::class, 'replyToStudent'])->name('students.message');
    Route::get('/schedule', [QuranTeacherController::class, 'schedule'])->name('schedule');
});

// ============================================================
// COUNSELOR ROUTES
// ============================================================

Route::middleware(['auth', 'counselor'])->prefix('counselor')->name('counselor.')->group(function () {
    Route::get('/availability', [CounselorAvailabilityController::class, 'index'])->name('availability.index');
    Route::post('/availability', [CounselorAvailabilityController::class, 'store'])->name('availability.store');
    Route::delete('/availability/{availability}', [CounselorAvailabilityController::class, 'destroy'])->name('availability.destroy');
    Route::get('/bookings', [CounselorBookingController::class, 'index'])->name('bookings.index');
    Route::get('/bookings/{booking}', [CounselorBookingController::class, 'show'])->name('bookings.show');
    Route::post('/bookings/{booking}/confirm', [CounselorBookingController::class, 'confirm'])->name('bookings.confirm');
    Route::post('/bookings/{booking}/complete', [CounselorBookingController::class, 'complete'])->name('bookings.complete');
    Route::post('/bookings/{booking}/cancel', [CounselorBookingController::class, 'cancel'])->name('bookings.cancel');
    Route::post('/bookings/{booking}/no-show', [CounselorBookingController::class, 'markNoShow'])->name('bookings.no-show');
    Route::post('/bookings/{booking}/reply', [CounselorBookingController::class, 'reply'])->name('bookings.reply');
});

// ============================================================
// MATCHMAKER ROUTES — browse-only, redacted (no CNIC/photo/contact); a
// contact detail is only visible once admin approves a specific request.
// ============================================================

Route::middleware(['auth', 'matchmaker', 'nc.presence'])->prefix('matchmaker')->name('matchmaker.')->group(function () {
    // NC attendance (owner, 28 Dec 2026, Hissa 1): the same JSON endpoints as the app, for the web panel.
    Route::get('/presence', [\App\Http\Controllers\Api\V1\Matchmaker\AttendanceController::class, 'presence'])->name('presence.show');
    Route::post('/presence', [\App\Http\Controllers\Api\V1\Matchmaker\AttendanceController::class, 'updatePresence'])->middleware('throttle:30,1')->name('presence.update');
    Route::post('/activity/batch', [\App\Http\Controllers\Api\V1\Matchmaker\AttendanceController::class, 'batch'])->middleware('throttle:30,1')->name('activity.batch');
    // A dashboard panel's clients, loaded when it is opened (Bad Gateway fix, 29 Dec 2026).
    Route::get('/dashboard-panel/{key}', [DashboardController::class, 'matchmakerPanel'])->name('dashboard.panel');

    Route::get('/nikah-profiles', [\App\Http\Controllers\Matchmaker\NikahBrowseController::class, 'index'])->name('nikah.index');
    Route::get('/nikah-requests', [\App\Http\Controllers\Matchmaker\NikahBrowseController::class, 'myRequests'])->name('nikah.requests');

    // Same walk-in wizard as admin's (App\Http\Controllers\Admin\
    // NikahProfileWizardController — its own authorizeProfileCreation()
    // already requires nikah.manage OR nikah.create-profile regardless of
    // which of these two route families was used to reach it), just under
    // a matchmaker-branded URL instead of /admin/... . Must stay registered
    // BEFORE the {profile} wildcard route below, or "create"/"review" would
    // themselves be swallowed as a {profile} id and 404.
    Route::get('/nikah-profiles/create', [\App\Http\Controllers\Admin\NikahProfileWizardController::class, 'start'])->name('nikah.profiles.create');
    Route::get('/nikah-profiles/create/step/{step}', [\App\Http\Controllers\Admin\NikahProfileWizardController::class, 'showStep'])->name('nikah.profiles.create.step');
    Route::post('/nikah-profiles/create/step/{step}', [\App\Http\Controllers\Admin\NikahProfileWizardController::class, 'saveStep'])->name('nikah.profiles.create.step.save');
    Route::get('/nikah-profiles/create/review', [\App\Http\Controllers\Admin\NikahProfileWizardController::class, 'review'])->name('nikah.profiles.create.review');
    Route::post('/nikah-profiles/create/finalize', [\App\Http\Controllers\Admin\NikahProfileWizardController::class, 'finalize'])->name('nikah.profiles.create.finalize');
    // Admin-only preview affordance — see skipStep()'s docblock.
    Route::post('/nikah-profiles/create/step/{step}/skip', [\App\Http\Controllers\Admin\NikahProfileWizardController::class, 'skipStep'])->name('nikah.profiles.create.step.skip');

    Route::get('/nikah-profiles/{profile}', [\App\Http\Controllers\Matchmaker\NikahBrowseController::class, 'show'])->name('nikah.show');
    Route::post('/nikah-profiles/{profile}/request-contact', [\App\Http\Controllers\Matchmaker\NikahBrowseController::class, 'requestContact'])->name('nikah.request-contact');
    Route::post('/nikah-profiles/{profile}/payment', [\App\Http\Controllers\Matchmaker\NikahBrowseController::class, 'submitPayment'])->name('nikah.payment.submit');
    // Customer service (CSR): verify queue + Verify/Reject (owner, 25 Dec 2026, audit CS2 b).
    Route::get('/verify-queue', [\App\Http\Controllers\Matchmaker\CustomerServiceController::class, 'queue'])->name('csr.queue');
    Route::post('/verify/{profile}/approve', [\App\Http\Controllers\Matchmaker\CustomerServiceController::class, 'approve'])->name('csr.approve');
    Route::post('/verify/{profile}/reject', [\App\Http\Controllers\Matchmaker\CustomerServiceController::class, 'reject'])->name('csr.reject');
    // Owner, 29 Dec 2026: customer service edits a client's Nikah profile like the admin does.
    Route::get('/verify/{profile}/edit', [\App\Http\Controllers\Matchmaker\CustomerServiceController::class, 'editProfile'])->name('csr.profile.edit');
    Route::put('/verify/{profile}', [\App\Http\Controllers\Matchmaker\CustomerServiceController::class, 'updateProfile'])->name('csr.profile.update');
    Route::post('/nikah-interests/{interest}/accept', [\App\Http\Controllers\Matchmaker\NikahBrowseController::class, 'acceptInterestOnBehalf'])->name('nikah.interests.accept');
    Route::post('/nikah-interests/{interest}/decline', [\App\Http\Controllers\Matchmaker\NikahBrowseController::class, 'declineInterestOnBehalf'])->name('nikah.interests.decline');

    // The matchmaker's own themed workspace — separate from /admin/leads
    // (which stays as admin's global oversight view), built on the exact
    // same Lead/LeadShortlistItem models. See Matchmaker\ClientController.
    Route::resource('clients', \App\Http\Controllers\Matchmaker\ClientController::class)->except(['edit', 'destroy'])->parameters(['clients' => 'lead']);
    Route::post('/clients/{lead}/quick-update', [\App\Http\Controllers\Matchmaker\ClientController::class, 'quickUpdate'])->name('clients.quick-update');
    Route::post('/clients/{lead}/contact', [\App\Http\Controllers\Matchmaker\ClientController::class, 'contactAction'])->middleware('throttle:60,1')->name('clients.contact');
    Route::get('/reopen-requests', [\App\Http\Controllers\Matchmaker\ClientController::class, 'reopenRequests'])->name('reopen-requests');
    Route::post('/clients/{lead}/convert', [\App\Http\Controllers\Matchmaker\ClientController::class, 'convert'])->name('clients.convert');
    Route::post('/clients/{lead}/link-profile', [\App\Http\Controllers\Matchmaker\ClientController::class, 'linkProfile'])->name('clients.link-profile');
    Route::post('/clients/{lead}/shortlist', [\App\Http\Controllers\Matchmaker\ClientController::class, 'addToShortlist'])->name('clients.shortlist.add');
    Route::delete('/clients/{lead}/shortlist/{item}', [\App\Http\Controllers\Matchmaker\ClientController::class, 'removeFromShortlist'])->name('clients.shortlist.remove');
    // Same actions as the NC app (audit M1, 25 Dec 2026)
    Route::post('/clients/{lead}/shortlist/{item}/finalize', [\App\Http\Controllers\Matchmaker\AppParityController::class, 'finalizeShortlist'])->name('clients.shortlist.finalize')->middleware('feature:shortlist');
    Route::post('/clients/{lead}/package-payment', [\App\Http\Controllers\Matchmaker\AppParityController::class, 'packagePayment'])->name('clients.package-payment')->middleware('feature:packages');
    Route::get('/notifications', [\App\Http\Controllers\Matchmaker\AppParityController::class, 'notifications'])->name('notifications');
    Route::get('/clients/{lead}/profile/edit', [\App\Http\Controllers\Matchmaker\AppParityController::class, 'editProfile'])->name('clients.profile.edit');
    Route::match(['put', 'post'], '/clients/{lead}/profile', [\App\Http\Controllers\Matchmaker\AppParityController::class, 'updateProfile'])->name('clients.profile.update');
    Route::post('/clients/{lead}/requirements', [\App\Http\Controllers\Matchmaker\ClientController::class, 'saveRequirement'])->name('clients.requirements.save');
    Route::post('/clients/{lead}/proposal-batches', [\App\Http\Controllers\Matchmaker\ClientController::class, 'createBatch'])->name('clients.batches.create');
    Route::post('/clients/{lead}/proposal-batches/{batch}/proposals', [\App\Http\Controllers\Matchmaker\ClientController::class, 'addProposal'])->name('clients.batches.proposals.add');
    Route::delete('/clients/{lead}/proposal-batches/{batch}/proposals/{proposal}', [\App\Http\Controllers\Matchmaker\ClientController::class, 'removeProposal'])->name('clients.batches.proposals.remove');
    Route::post('/clients/{lead}/proposal-batches/{batch}/send', [\App\Http\Controllers\Matchmaker\ClientController::class, 'sendBatch'])->name('clients.batches.send');
    Route::post('/clients/{lead}/set-password', [\App\Http\Controllers\Matchmaker\ClientController::class, 'setLoginPassword'])->name('clients.set-password');
    Route::post('/clients/{lead}/consents', [\App\Http\Controllers\Matchmaker\ClientController::class, 'recordConsent'])->name('clients.consents.record');
    Route::post('/clients/{lead}/consents/request', [\App\Http\Controllers\Matchmaker\ClientController::class, 'requestConsent'])->name('clients.consents.request');
    Route::post('/clients/{lead}/consents/{consent}/revoke', [\App\Http\Controllers\Matchmaker\ClientController::class, 'revokeConsent'])->name('clients.consents.revoke');

    Route::get('/commissions', [\App\Http\Controllers\Matchmaker\CommissionController::class, 'index'])->name('commissions.index');
    Route::get('/performance', [\App\Http\Controllers\Matchmaker\PerformanceController::class, 'index'])->name('performance.index');
});

// Nikah Counselor Agreement + NDA acceptance. Auth is the app-issued
// agreement_link_token (checked in assertValidToken(), tied to one
// specific application) plus the last-7-digits-of-mobile step — that's
// already a full authentication chain, so this deliberately skips
// Laravel's signed-URL middleware to keep the shareable link short and
// clean (no &signature=... hash) for social/WhatsApp sharing. Throttled
// since there's no separate rate limit on the last-7-digits guess.
Route::prefix('nda-agreement')->name('public.matchmaker-agreement.')->group(function () {
    Route::get('/{matchmakerApplication}', [\App\Http\Controllers\Public\MatchmakerAgreementController::class, 'show'])->name('show');
    Route::post('/{matchmakerApplication}/verify', [\App\Http\Controllers\Public\MatchmakerAgreementController::class, 'verify'])->name('verify')->middleware('throttle:10,1');
    Route::post('/{matchmakerApplication}/accept', [\App\Http\Controllers\Public\MatchmakerAgreementController::class, 'accept'])->name('accept')->middleware('throttle:10,1');
});

// Public Nikah Counselor Code of Conduct — a static, generic page (unlike
// the signed Agreement above, this isn't personalized/binding-acceptance,
// it's the same trust-building "here's what we hold counselors to" page
// linked from the footer and certificate verify page.
Route::view('/nikah-counselor/code-of-conduct', 'nikah-counselor.code-of-conduct')->name('nikah-counselor.code-of-conduct');

// Public Nikah Counselor Guide — the full step-by-step walkthrough (apply ->
// get certified -> find people online -> register a client -> commission ->
// matchmaking). Commission/package figures are pulled live from
// CommissionRule/NikahPackage so the page never drifts from what admin has
// actually configured in Settings -> Commission Rules.
Route::get('/nikah-counselor/guide', function () {
    $tiers = collect(\App\Models\MatchmakerApplication::LEVELS)->map(function ($label, $key) {
        $verified = \App\Models\CommissionRule::findFor('verified_profile', null, $key);
        $first = \App\Models\CommissionRule::findFor('package', null, $key, false);
        $renewal = \App\Models\CommissionRule::findFor('package', null, $key, true);

        return [
            'key' => $key,
            'label' => $label,
            'verified_amount' => $verified?->rate_value,
            'package_first_pct' => $first?->rate_value,
            'package_renewal_pct' => $renewal?->rate_value,
            'threshold' => \App\Models\MatchmakerApplication::PROMOTION_THRESHOLDS[$key] ?? null,
        ];
    })->values();

    $packages = \App\Models\NikahPackage::public()->ordered()->get();
    $verificationFee = setting('nikah_verification_fee', config('services.nikah.verification_fee'));

    return view('nikah-counselor.guide', compact('tiers', 'packages', 'verificationFee'));
})->name('nikah-counselor.guide');

// GitHub push webhook — see DeployWebhookController and docs/deployment.md.
// Auth is the HMAC signature GitHub signs the payload with (DEPLOY_WEBHOOK_SECRET),
// not a session, so this deliberately sits outside any auth middleware.
Route::post('/webhooks/github-deploy', [\App\Http\Controllers\DeployWebhookController::class, 'handle'])
    ->name('webhooks.github-deploy')
    ->middleware('throttle:30,1');

require __DIR__ . '/auth.php';
