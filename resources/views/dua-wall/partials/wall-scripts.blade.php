{{-- Shared infinite-scroll + reaction + save JS for any page rendering the
     #dua-grid feed (dua-wall.index, dua-wall.saved). Included (not a
     component) — expects $feedUrl and $paginated from the including view. --}}
<script>
    const WALL_REACTIONS = {!! json_encode(collect(\App\Models\Reaction::TYPES)->map(fn ($t) => [$t[0], __('db.' . $t[1])])) !!};
    function wallBurst(el, emoji) {
        const b = document.createElement('span');
        b.textContent = emoji;
        b.className = 'wall-burst';
        el.style.position = el.style.position || 'relative';
        el.appendChild(b);
        setTimeout(() => b.remove(), 800);
    }
    (function () {
        const grid = document.getElementById('dua-grid');
        const sentinel = document.getElementById('dua-scroll-sentinel');
        const loadingEl = document.getElementById('dua-scroll-loading');
        const endEl = document.getElementById('dua-scroll-end');
        const loadMoreBtn = document.getElementById('dua-scroll-load-more');

        let page = 1;
        let hasMore = {{ $paginated->hasMorePages() ? 'true' : 'false' }};
        let loading = false;

        async function loadNextPage() {
            if (loading || !hasMore) return;
            loading = true;
            loadMoreBtn.classList.add('hidden');
            loadingEl.classList.remove('hidden');
            loadingEl.classList.add('flex');

            page += 1;
            const params = new URLSearchParams(window.location.search);
            params.set('page', page);

            try {
                const res = await fetch('{{ $feedUrl }}?' + params.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                });
                const data = await res.json();
                if (data.html && data.html.trim()) {
                    grid.insertAdjacentHTML('beforeend', data.html);
                }
                hasMore = data.has_more;
            } catch (e) {
                hasMore = false;
            }

            loading = false;
            loadingEl.classList.add('hidden');
            loadingEl.classList.remove('flex');
            if (hasMore) {
                loadMoreBtn.classList.remove('hidden');
            } else {
                endEl.classList.remove('hidden');
                if (observer) observer.disconnect();
            }
        }

        let observer = null;
        if (hasMore && grid && sentinel && loadMoreBtn) {
            loadMoreBtn.addEventListener('click', loadNextPage);
            observer = new IntersectionObserver((entries) => {
                if (entries[0].isIntersecting) loadNextPage();
            }, { rootMargin: '400px' });
            observer.observe(sentinel);
        } else if (endEl) {
            // A single post's page has no feed footer; without this guard the whole script stopped here
            // and reactions/comments did not work on shared post links.
            endEl.classList.remove('hidden');
        }

        // Reactions — delegated so it keeps working on cards appended by infinite scroll.
        // A user has one active reaction per post: tapping their current type removes it,
        // tapping a different type swaps it.
        document.addEventListener('click', async function (event) {
            const btn = event.target.closest('[data-react]');
            if (!btn) return;
            event.preventDefault();

            const group = btn.closest('[data-reaction-group]');

            try {
                const res = await fetch(btn.dataset.url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ type: btn.dataset.type }),
                });
                const data = await res.json();

                group.querySelectorAll('[data-react]').forEach((b) => {
                    const active = data.reacted && b.dataset.type === data.type;
                    b.classList.toggle('bg-teal-50', active);
                    b.classList.toggle('border-teal-300', active);
                    b.classList.toggle('text-[--teal]', active);
                    b.classList.toggle('border-gray-200', !active);
                    b.classList.toggle('text-gray-500', !active);
                });

                const total = group.querySelector('.reaction-total');
                if (total) {
                    total.textContent = data.count > 0 ? data.count : '';
                    total.classList.toggle('hidden', data.count === 0);
                }

                // Wall v2: one main button + a summary row above the actions.
                const card = group.closest('[data-wall-card]');
                const main = group.querySelector('[data-react-main]');
                if (main) {
                    const shown = data.reacted ? data.type : main.dataset.default;
                    main.dataset.type = shown;
                    main.querySelector('[data-react-icon]').textContent = WALL_REACTIONS[shown][0];
                    main.querySelector('[data-react-label]').textContent = WALL_REACTIONS[shown][1];
                    main.classList.toggle('text-[--teal]', !!data.reacted);
                    main.classList.remove('bg-teal-50', 'border-teal-300', 'border-gray-200', 'text-gray-500');
                    if (data.reacted) wallBurst(main, WALL_REACTIONS[data.type][0]);
                }
                if (card) {
                    const sum = card.querySelector('[data-react-summary]');
                    if (sum) {
                        sum.classList.toggle('invisible', data.count === 0);
                        sum.querySelector('.reaction-total').textContent = data.count > 0 ? data.count : '';
                        const em = sum.querySelector('[data-react-emojis]');
                        if (data.reacted && !em.textContent.includes(WALL_REACTIONS[data.type][0])) {
                            em.textContent = (WALL_REACTIONS[data.type][0] + em.textContent).slice(0, 6);
                        }
                        if (data.count === 0) em.textContent = '';
                    }
                }
            } catch (e) {
                // silently ignore — worst case the tap just didn't register
            }
        });

        // Save/bookmark — same delegated-click approach as reactions.
        document.addEventListener('click', async function (event) {
            const btn = event.target.closest('[data-save]');
            if (!btn) return;
            event.preventDefault();

            try {
                const res = await fetch(btn.dataset.url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                });
                const data = await res.json();

                btn.classList.toggle('bg-amber-50', data.saved);
                btn.classList.toggle('border-amber-300', data.saved);
                btn.classList.toggle('text-amber-700', data.saved);
                btn.classList.toggle('border-gray-200', !data.saved);
                btn.classList.toggle('text-gray-500', !data.saved);
                btn.querySelector('[data-save-icon]').textContent = data.saved ? '🔖' : '📑';
                btn.querySelector('[data-save-label]').textContent = data.saved ? '{{ __('db.Saved') }}' : '{{ __('db.Save') }}';

                // On the Saved page itself, un-saving should drop the card
                // from the list immediately rather than leave a stale item.
                if (!data.saved && grid.dataset.pruneOnUnsave === '1') {
                    btn.closest('#dua-grid > div')?.remove();
                }
            } catch (e) {
                // silently ignore — worst case the tap just didn't register
            }
        });

        // Poll voting — delegated like reactions/save above. Any option tap
        // (including on an already-voted poll, to change the vote) sends
        // the full results back and repaints every option's fill/percentage
        // in the same poll, not just the tapped one.
        document.addEventListener('click', async function (event) {
            const btn = event.target.closest('[data-vote-option]');
            if (!btn || btn.disabled) return;
            event.preventDefault();

            const poll = btn.closest('[data-poll]');

            try {
                const res = await fetch(poll.dataset.voteUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ option_index: btn.dataset.index }),
                });
                const data = await res.json();

                let total = 0;
                data.results.forEach((option) => {
                    total += option.votes;
                    const optionBtn = poll.querySelector('[data-vote-option][data-index="' + option.index + '"]');
                    if (!optionBtn) return;

                    const active = option.index === data.my_vote;
                    optionBtn.classList.toggle('border-teal-400', active);
                    optionBtn.classList.toggle('bg-teal-50/40', active);
                    optionBtn.classList.toggle('border-gray-200', !active);

                    optionBtn.querySelector('.poll-fill').style.width = option.percentage + '%';
                    const pct = optionBtn.querySelector('.poll-pct');
                    pct.textContent = option.percentage + '%';
                    pct.classList.remove('hidden');
                });

                const totalEl = poll.querySelector('.poll-total');
                if (totalEl) {
                    totalEl.textContent = total + (total === 1 ? ' vote' : ' votes');
                }
            } catch (e) {
                // silently ignore — worst case the tap just didn't register
            }
        });

        // Comments — thread-id links a toggle button to its container
        // (and any post/reply form it's holding) regardless of how deep
        // that container is nested inside the card's markup.
        function commentsContainerFor(threadId) {
            return document.querySelector('[data-comments-container][data-thread-id="' + threadId + '"]');
        }
        function commentsCountBadgeFor(threadId) {
            return document.querySelector('[data-comments-toggle][data-thread-id="' + threadId + '"] [data-comments-count]');
        }
        function syncCommentsCount(container) {
            const badge = commentsCountBadgeFor(container.dataset.threadId);
            if (badge) badge.textContent = container.querySelectorAll('[data-comment-id]').length;
        }

        document.addEventListener('click', async function (event) {
            const toggle = event.target.closest('[data-comments-toggle]');
            if (!toggle) return;
            event.preventDefault();
            // On a post's own page the comments are already open: jump to the box instead.
            if (toggle.closest('[data-detail]')) {
                const box = document.querySelector('#comments textarea');
                if (box) { box.scrollIntoView({ behavior: 'smooth', block: 'center' }); box.focus(); }
                else document.getElementById('comments')?.scrollIntoView({ behavior: 'smooth' });
                return;
            }

            const container = commentsContainerFor(toggle.dataset.threadId);
            const opening = container.classList.contains('hidden');
            container.classList.toggle('hidden');
            const preview = document.querySelector('[data-comment-preview][data-thread-id="' + toggle.dataset.threadId + '"]');
            if (preview) preview.classList.toggle('hidden', opening);
            if (!opening || container.dataset.loaded === '1') return;

            try {
                const res = await fetch(toggle.dataset.commentsUrl, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                });
                const data = await res.json();
                container.innerHTML = data.html;
                container.dataset.loaded = '1';
            } catch (e) {
                container.innerHTML = '<p class="text-xs text-red-500">{{ __('db.Could not load comments.') }}</p>';
            }
        });

        document.addEventListener('submit', async function (event) {
            const form = event.target.closest('[data-comment-form]');
            if (!form) return;
            event.preventDefault();

            const container = form.closest('[data-comments-container]');
            const textarea = form.querySelector('textarea');
            const button = form.querySelector('button');
            button.disabled = true;

            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: new FormData(form),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    // e.g. stopped from posting by the admin: say why (W1, 29 Dec 2026).
                    const first = data.errors ? Object.values(data.errors)[0][0] : null;
                    throw new Error(first || data.message || @js(__('db.Something went wrong. Please try again.')));
                }
                container.innerHTML = data.html;
                container.dataset.loaded = '1';
                syncCommentsCount(container);
                if (data.message) {
                    // W2: a link / phone from a newer member waits for the admin.
                    const note = document.createElement('p');
                    note.className = 'text-xs font-semibold text-amber-700 bg-amber-50 rounded-lg px-3 py-2 mb-2';
                    note.textContent = data.message;
                    container.prepend(note);
                }
            } catch (e) {
                textarea.disabled = false;
                button.disabled = false;
                let err = form.querySelector('[data-comment-error]');
                if (!err) {
                    err = document.createElement('p');
                    err.dataset.commentError = '';
                    err.className = 'text-xs font-semibold text-red-600 mt-1';
                    form.appendChild(err);
                }
                err.textContent = e.message && e.message !== 'Failed to fetch' ? e.message : @js(__('db.Something went wrong. Please try again.'));
            }
        });

        document.addEventListener('click', function (event) {
            const toggle = event.target.closest('[data-reply-toggle]');
            if (!toggle) return;
            event.preventDefault();

            const form = toggle.closest('[data-comment-id]')?.querySelector(':scope > div > [data-comment-form]');
            if (!form) return;
            form.classList.toggle('hidden');
            if (!form.classList.contains('hidden')) form.querySelector('textarea')?.focus();
        });

        document.addEventListener('click', async function (event) {
            const btn = event.target.closest('[data-comment-delete]');
            if (!btn) return;
            event.preventDefault();
            if (!confirm('{{ __('db.Delete this comment?') }}')) return;

            const commentEl = btn.closest('[data-comment-id]');
            const container = btn.closest('[data-comments-container]');

            try {
                const res = await fetch(btn.dataset.url, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                });
                if (!res.ok) throw new Error('failed');
                commentEl.remove();
                if (container) syncCommentsCount(container);
            } catch (e) {
                // silently ignore — worst case the delete just didn't register
            }
        });
        // Wall v2: double tap a picture or the text to react with the card's default reaction.
        let lastTap = 0;
        document.addEventListener('click', function (event) {
            const zone = event.target.closest('[data-dbl-react]');
            if (!zone || event.target.closest('a,button,video,[data-lightbox]')) { if (!event.target.closest('[data-lightbox]')) return; }
            const now = Date.now();
            if (now - lastTap < 320) {
                const card = zone.closest('[data-wall-card]');
                const main = card && card.querySelector('[data-react-main]');
                if (main && !main.classList.contains('text-[--teal]')) {
                    main.dataset.type = main.dataset.default;
                    main.click();
                }
                if (main) wallBurst(zone, WALL_REACTIONS[main.dataset.default][0]);
                lastTap = 0;
                event.preventDefault();
                return;
            }
            lastTap = now;
            const img = event.target.closest('[data-lightbox]');
            if (img) setTimeout(() => { if (lastTap === now) openLightbox(img.src); }, 330);
            // Facebook-style: one tap on a post's text in the feed opens that post's own page.
            const card = zone.closest('[data-wall-card]');
            if (!img && zone.matches('[data-open-post]') && card && !card.hasAttribute('data-detail') && !window.getSelection().toString()) {
                setTimeout(() => { if (lastTap === now) window.location.href = card.dataset.permalink; }, 330);
            }
        });

        // Tap a picture to see it large.
        function openLightbox(src) {
            const o = document.createElement('div');
            o.className = 'fixed inset-0 z-[100] bg-black/90 flex items-center justify-center p-2';
            o.innerHTML = '<img class="max-w-full max-h-full object-contain" alt=""><button type="button" class="absolute top-3 end-3 text-white text-3xl leading-none px-3" aria-label="Close">×</button>';
            o.querySelector('img').src = src;
            o.addEventListener('click', () => o.remove());
            document.addEventListener('keydown', function esc(e) { if (e.key === 'Escape') { o.remove(); document.removeEventListener('keydown', esc); } });
            document.body.appendChild(o);
        }

        // Carousel dots and "2/5" counter follow the swipe.
        document.addEventListener('scroll', function (event) {
            const track = event.target;
            if (!(track instanceof Element) || !track.matches('[data-carousel-track]')) return;
            const i = Math.round(Math.abs(track.scrollLeft) / track.clientWidth);
            const box = track.closest('[data-carousel]');
            box.querySelectorAll('[data-carousel-dots] span').forEach((d, k) => { d.classList.toggle('bg-white', k === i); d.classList.toggle('bg-white/50', k !== i); });
            const c = box.querySelector('[data-carousel-count]');
            if (c) c.textContent = (i + 1) + '/' + box.querySelectorAll('[data-carousel-dots] span').length;
        }, true);

        // Edit your own comment in place.
        document.addEventListener('click', async function (event) {
            const btn = event.target.closest('[data-comment-edit]');
            if (!btn) return;
            event.preventDefault();
            const wrap = btn.closest('[data-comment-id]');
            const bodyEl = wrap.querySelector('[data-comment-body]');
            if (wrap.querySelector('[data-comment-editor]')) return;
            const box = document.createElement('div');
            box.setAttribute('data-comment-editor', '');
            box.className = 'mt-1';
            box.innerHTML = '<textarea rows="2" maxlength="1000" class="w-full border-gray-300 rounded-lg text-sm focus:border-[--teal] focus:ring-[--teal]"></textarea>'
                + '<div class="flex gap-2 mt-1"><button type="button" data-save-edit class="text-white text-xs font-semibold px-3 py-1 rounded-lg" style="background: var(--teal)">{{ __('db.Save') }}</button>'
                + '<button type="button" data-cancel-edit class="text-xs font-semibold text-gray-500">{{ __('db.Cancel') }}</button></div>';
            box.querySelector('textarea').value = bodyEl.textContent.trim();
            bodyEl.after(box);
            bodyEl.classList.add('hidden');
            box.querySelector('[data-cancel-edit]').onclick = () => { box.remove(); bodyEl.classList.remove('hidden'); };
            box.querySelector('[data-save-edit]').onclick = async () => {
                const text = box.querySelector('textarea').value.trim();
                if (!text) return;
                try {
                    const res = await fetch(btn.dataset.url, {
                        method: 'PATCH',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json',
                        },
                        body: JSON.stringify({ body: text }),
                    });
                    if (!res.ok) throw new Error('failed');
                    const data = await res.json();
                    bodyEl.textContent = data.body;
                    box.remove(); bodyEl.classList.remove('hidden');
                    const tag = wrap.querySelector('[data-edited]'); if (tag) tag.classList.remove('hidden');
                } catch (e) {}
            };
        });
    })();
</script>
@auth
{{-- Report a post or a comment (owner, 29 Dec 2026, W1). One dialog for the page. --}}
<dialog id="wall-report-dialog" class="rounded-2xl p-0 w-[92vw] max-w-sm shadow-2xl backdrop:bg-black/40">
    <form method="dialog" class="p-5 space-y-3" data-report-form>
        <h3 class="text-lg font-bold text-gray-800">🚩 {{ __('db.Report') }}</h3>
        <p class="text-sm text-gray-500">{{ __('db.Why should our team look at this?') }}</p>
        <div class="space-y-1.5">
            @foreach (\App\Support\WallModeration::REASONS as $key => $label)
            <label class="flex items-center gap-2 text-sm text-gray-700 rounded-lg border border-gray-200 px-3 py-2 cursor-pointer has-[:checked]:border-red-400 has-[:checked]:bg-red-50">
                <input type="radio" name="reason" value="{{ $key }}" class="text-red-600 focus:ring-red-500"> {{ __('db.' . $label) }}
            </label>
            @endforeach
        </div>
        <textarea name="note" rows="2" maxlength="500" placeholder="{{ __('db.Anything to add? (optional)') }}" class="w-full border-gray-300 rounded-lg text-sm"></textarea>
        <p class="text-sm font-semibold hidden" data-report-msg></p>
        <div class="flex gap-2 justify-end">
            <button type="button" data-report-cancel class="px-4 py-2 rounded-lg text-sm font-semibold bg-gray-100 text-gray-700 hover:bg-gray-200">{{ __('db.Cancel') }}</button>
            <button type="submit" data-report-send class="px-4 py-2 rounded-lg text-sm font-semibold text-white bg-red-600 hover:bg-red-700 transition hover:-translate-y-0.5">{{ __('db.Send report') }}</button>
        </div>
    </form>
</dialog>
<script>
    (function () {
        const dlg = document.getElementById('wall-report-dialog');
        if (!dlg) return;
        const form = dlg.querySelector('[data-report-form]');
        const msg = dlg.querySelector('[data-report-msg]');
        const send = dlg.querySelector('[data-report-send]');
        let target = null;
        const say = (text, ok) => { msg.textContent = text; msg.className = 'text-sm font-semibold ' + (ok ? 'text-emerald-700' : 'text-red-600'); };

        document.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-report]');
            if (!btn) return;
            event.preventDefault();
            target = btn;
            form.reset(); msg.className = 'hidden'; send.disabled = false;
            dlg.showModal();
        });
        dlg.querySelector('[data-report-cancel]').addEventListener('click', () => dlg.close());

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            const reason = form.querySelector('input[name="reason"]:checked');
            if (!reason) { say(@js(__('db.Choose why you are reporting it.')), false); return; }
            send.disabled = true;
            try {
                const res = await fetch(@js(route('wall.report')), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ type: target.dataset.type, id: target.dataset.id, reason: reason.value, note: form.note.value }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = data.errors ? Object.values(data.errors)[0][0] : null;
                    say(first || data.message || @js(__('db.Something went wrong. Please try again.')), false);
                    send.disabled = false;
                    return;
                }
                say(data.message, true);
                target.disabled = true;
                if (data.hidden) target.closest('[data-comment-id]')?.remove();
                setTimeout(() => dlg.close(), 1600);
            } catch (e) {
                say(@js(__('db.Something went wrong. Please try again.')), false);
                send.disabled = false;
            }
        });
    })();
</script>
@endauth
