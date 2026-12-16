document.addEventListener('DOMContentLoaded', () => {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    const DISCOVER_INTERVAL_MS = 4000;

    const initDiscoverStack = () => {
        const wrap = document.querySelector('.discover-stack-wrap');
        const stage = wrap?.querySelector('.discover-stage');
        if (!wrap || !stage) {
            return;
        }
        const cards = [...stage.querySelectorAll('.discover-card')];
        const dots = [...wrap.querySelectorAll('[data-discover-dot]')];
        const prevBtn = wrap.querySelector('[data-discover-prev]');
        const nextBtn = wrap.querySelector('[data-discover-next]');
        const pauseBtn = wrap.querySelector('[data-discover-pause]');
        const pauseIcon = wrap.querySelector('.discover-icon-pause');
        const playIcon = wrap.querySelector('.discover-icon-play');
        if (!cards.length) {
            return;
        }

        wrap.style.setProperty('--discover-interval', `${DISCOVER_INTERVAL_MS}ms`);

        const total = cards.length;
        let currentIndex = 0;
        let userPaused = false;
        let isInView = false;
        let hasFocusWithin = false;
        let timerId = null;
        let exitTimerId = null;
        let touchStartX = 0;
        let touchStartY = 0;

        const syncLiveRegion = (isManual) => {
            if (userPaused || isManual || prefersReducedMotion.matches) {
                stage.setAttribute('aria-live', 'polite');
            } else {
                stage.setAttribute('aria-live', 'off');
            }
        };

        const renderStates = (outgoingIndex = null) => {
            cards.forEach((card, idx) => {
                const offset = (idx - currentIndex + total) % total;
                let state = 'hidden';
                if (idx === currentIndex) {
                    state = 'active';
                } else if (outgoingIndex !== null && idx === outgoingIndex) {
                    state = 'exiting';
                } else if (offset === 1) {
                    state = 'next';
                } else if (offset === 2) {
                    state = 'far';
                }
                card.dataset.state = state;

                if (idx === currentIndex) {
                    card.removeAttribute('inert');
                    card.removeAttribute('aria-hidden');
                } else {
                    card.setAttribute('inert', '');
                    card.setAttribute('aria-hidden', 'true');
                }
            });

            dots.forEach((dot, idx) => {
                const isActive = idx === currentIndex;
                dot.classList.toggle('is-active', isActive);
                if (isActive) {
                    dot.setAttribute('aria-current', 'true');
                    const fill = dot.querySelector('.discover-dot-fill');
                    if (fill) {
                        fill.style.animation = 'none';
                        void fill.offsetWidth;
                        fill.style.animation = '';
                    }
                } else {
                    dot.removeAttribute('aria-current');
                }
            });
        };

        const canAutoplay = () => (
            !userPaused
            && isInView
            && !document.hidden
            && !hasFocusWithin
            && !prefersReducedMotion.matches
        );

        const clearTimer = () => {
            if (timerId !== null) {
                window.clearTimeout(timerId);
                timerId = null;
            }
        };

        const syncPausedClass = () => {
            wrap.classList.toggle('is-paused', !canAutoplay());
        };

        const scheduleNext = () => {
            clearTimer();
            syncPausedClass();
            if (!canAutoplay()) {
                return;
            }
            timerId = window.setTimeout(() => {
                goTo((currentIndex + 1) % total, false);
            }, DISCOVER_INTERVAL_MS);
        };

        const goTo = (targetIndex, isManual = true) => {
            const normalized = ((targetIndex % total) + total) % total;
            if (normalized === currentIndex && !isManual) {
                scheduleNext();
                return;
            }
            const outgoing = normalized !== currentIndex ? currentIndex : null;
            currentIndex = normalized;

            if (exitTimerId !== null) {
                window.clearTimeout(exitTimerId);
                exitTimerId = null;
            }

            syncLiveRegion(isManual);
            renderStates(outgoing);

            if (outgoing !== null && !prefersReducedMotion.matches) {
                exitTimerId = window.setTimeout(() => {
                    exitTimerId = null;
                    renderStates(null);
                }, 620);
            }

            scheduleNext();
        };

        const setUserPaused = (paused) => {
            userPaused = paused;
            if (pauseBtn) {
                pauseBtn.setAttribute('aria-pressed', String(paused));
                pauseBtn.setAttribute('aria-label', paused ? 'Play autoplay' : 'Pause autoplay');
            }
            if (pauseIcon && playIcon) {
                pauseIcon.hidden = paused;
                playIcon.hidden = !paused;
            }
            syncLiveRegion(paused);
            if (paused) {
                clearTimer();
                syncPausedClass();
            } else {
                scheduleNext();
            }
        };

        dots.forEach((dot) => {
            dot.addEventListener('click', () => {
                const idx = Number(dot.dataset.discoverDot);
                if (!Number.isNaN(idx)) {
                    goTo(idx, true);
                }
            });
        });

        cards.forEach((card) => {
            card.addEventListener('click', (event) => {
                if (card.dataset.state === 'next' || card.dataset.state === 'far') {
                    event.preventDefault();
                    const idx = Number(card.dataset.index);
                    if (!Number.isNaN(idx)) {
                        goTo(idx, true);
                    }
                }
            });
        });

        prevBtn?.addEventListener('click', () => goTo(currentIndex - 1, true));
        nextBtn?.addEventListener('click', () => goTo(currentIndex + 1, true));
        pauseBtn?.addEventListener('click', () => setUserPaused(!userPaused));

        wrap.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowRight') {
                event.preventDefault();
                goTo(currentIndex + 1, true);
            } else if (event.key === 'ArrowLeft') {
                event.preventDefault();
                goTo(currentIndex - 1, true);
            }
        });

        stage.addEventListener('touchstart', (event) => {
            const touch = event.changedTouches[0];
            if (!touch) {
                return;
            }
            touchStartX = touch.clientX;
            touchStartY = touch.clientY;
        }, { passive: true });

        stage.addEventListener('touchend', (event) => {
            const touch = event.changedTouches[0];
            if (!touch) {
                return;
            }
            const dx = touch.clientX - touchStartX;
            const dy = touch.clientY - touchStartY;
            if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) {
                goTo(dx < 0 ? currentIndex + 1 : currentIndex - 1, true);
            }
        }, { passive: true });

        wrap.addEventListener('focusin', () => {
            hasFocusWithin = true;
            clearTimer();
            syncPausedClass();
        });

        wrap.addEventListener('focusout', (event) => {
            if (!wrap.contains(event.relatedTarget)) {
                hasFocusWithin = false;
                scheduleNext();
            }
        });

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                clearTimer();
                syncPausedClass();
            } else {
                scheduleNext();
            }
        });

        if (typeof prefersReducedMotion.addEventListener === 'function') {
            prefersReducedMotion.addEventListener('change', () => {
                syncLiveRegion(false);
                if (prefersReducedMotion.matches) {
                    clearTimer();
                    syncPausedClass();
                } else {
                    scheduleNext();
                }
            });
        }

        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver(
                (entries) => {
                    isInView = entries.some((entry) => entry.isIntersecting);
                    if (isInView) {
                        scheduleNext();
                    } else {
                        clearTimer();
                        syncPausedClass();
                    }
                },
                { threshold: 0.2 }
            );
            observer.observe(wrap);
        } else {
            isInView = true;
            scheduleNext();
        }

        renderStates(null);
        syncPausedClass();
    };

    initDiscoverStack();
});
