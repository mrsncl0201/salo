document.addEventListener('DOMContentLoaded', () => {
    document.documentElement.classList.add('js-enhanced');
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    // Guest mobile navigation toggle
    const guestMenuToggle = document.querySelector('.guest-menu-toggle');
    const guestMobileMenu = document.querySelector('#guest-mobile-menu');
    if (guestMenuToggle && guestMobileMenu) {
        const setGuestMenuOpen = (isOpen) => {
            guestMobileMenu.hidden = !isOpen;
            guestMenuToggle.setAttribute('aria-expanded', String(isOpen));
            guestMenuToggle.setAttribute(
                'aria-label',
                isOpen
                    ? guestMenuToggle.dataset.closeLabel || 'Close navigation menu'
                    : guestMenuToggle.dataset.openLabel || 'Open navigation menu'
            );
        };

        guestMenuToggle.addEventListener('click', () => {
            setGuestMenuOpen(guestMobileMenu.hidden);
        });

        guestMobileMenu.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => setGuestMenuOpen(false));
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !guestMobileMenu.hidden) {
                setGuestMenuOpen(false);
                guestMenuToggle.focus();
            }
        });
    }

    // Scroll-responsive ambient gradients and hero glide progress
    const heroEl = document.querySelector('.logged-hero, .hero');
    let scrollTicking = false;

    const updateScrollVars = () => {
        scrollTicking = false;
        if (prefersReducedMotion.matches) {
            document.documentElement.style.setProperty('--scroll-progress', '0');
            document.documentElement.style.setProperty('--hero-progress', '0');
            return;
        }
        const docHeight = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
        const scrollProgress = Math.min(1, Math.max(0, window.scrollY / docHeight));
        document.documentElement.style.setProperty('--scroll-progress', scrollProgress.toFixed(4));

        if (heroEl) {
            const heroHeight = Math.max(240, heroEl.offsetHeight);
            const heroProgress = Math.min(1, Math.max(0, window.scrollY / heroHeight));
            document.documentElement.style.setProperty('--hero-progress', heroProgress.toFixed(4));
        }
    };

    updateScrollVars();
    window.addEventListener(
        'scroll',
        () => {
            if (!scrollTicking) {
                scrollTicking = true;
                window.requestAnimationFrame(updateScrollVars);
            }
        },
        { passive: true }
    );

    // Keep all page sections immediately visible on scroll without delayed fade-ins.

    // Progressive "Load more services" on Explore Services
    const loadMoreBtn = document.querySelector('[data-load-more-btn]');
    const catalogGrid = document.querySelector('[data-catalog-grid]');
    if (loadMoreBtn && catalogGrid) {
        const countEl = document.querySelector('[data-catalog-count]');
        const wrapEl = document.querySelector('[data-load-more-wrap]');
        const step = Number.parseInt(loadMoreBtn.dataset.step || '12', 10) || 12;

        loadMoreBtn.addEventListener('click', (event) => {
            const hiddenCards = [...catalogGrid.querySelectorAll('[data-catalog-extra][hidden]')];
            if (!hiddenCards.length) {
                return;
            }
            event.preventDefault();
            hiddenCards.slice(0, step).forEach((card) => {
                card.hidden = false;
                card.removeAttribute('data-catalog-extra');
            });
            const remaining = catalogGrid.querySelectorAll('[data-catalog-extra][hidden]').length;
            const total = Number.parseInt(countEl?.dataset.total || '0', 10);
            const visibleCount = total - remaining;
            if (countEl && total > 0) {
                countEl.textContent = `Showing ${visibleCount} of ${total} service${total === 1 ? '' : 's'}`;
            }
            if (remaining === 0 && wrapEl) {
                wrapEl.hidden = true;
            }
        });
    }

    const adminCreatePanel = document.querySelector('#administrator-form');
    const openAdminFormButton = document.querySelector('[data-open-admin-form]');

    if (adminCreatePanel && openAdminFormButton) {
        const setAdminFormOpen = (isOpen, shouldScroll = false) => {
            adminCreatePanel.hidden = !isOpen;
            openAdminFormButton.setAttribute('aria-expanded', String(isOpen));
            openAdminFormButton.textContent = isOpen ? 'Close form' : 'Add Administrator';
            if (isOpen && shouldScroll) {
                adminCreatePanel.scrollIntoView({
                    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                        ? 'auto'
                        : 'smooth',
                    block: 'start',
                });
            }
        };

        setAdminFormOpen(!adminCreatePanel.hidden);
        openAdminFormButton.addEventListener('click', () => {
            setAdminFormOpen(adminCreatePanel.hidden, true);
        });
    }

    const workflowPages = new Set([
        'dashboard.php',
        'events.php',
        'services.php',
        'book.php',
        'bookings.php',
        'provider.php',
        'admin.php',
        'service.php',
        'browse-events.php',
        'profile.php',
        'event-detail.php',
    ]);
    const visitedKey = 'salo.visited-workflow-links';
    let visitedPages = [];
    const currentPage = window.location.pathname.split('/').pop() || 'index.php';
    const navigationType = performance.getEntriesByType('navigation')[0]?.type;

    try {
        if (currentPage === 'login.php' || navigationType === 'reload') {
            sessionStorage.removeItem(visitedKey);
        }

        const storedLinks = JSON.parse(sessionStorage.getItem(visitedKey) || '[]');
        if (Array.isArray(storedLinks)) {
            visitedPages = storedLinks.filter((link) => typeof link === 'string');
        }
    } catch (error) {
        console.warn('Workflow visit history is unavailable in this browser session.', error);
    }

    const pageForLink = (link) => {
        const url = new URL(link.href, window.location.href);
        const page = url.pathname.split('/').pop();
        return url.origin === window.location.origin && workflowPages.has(page)
            ? `${url.pathname}${url.search}${url.hash}`
            : null;
    };

    const markCurrentArea = () => {
        document.querySelectorAll(
            '.nav-links a[href], .menu-link[href], .customer-drawer-links a[href]'
        ).forEach((link) => {
            const url = new URL(link.href, window.location.href);
            const page = url.pathname.split('/').pop();
            const activePages = link.dataset.activePages
                ? link.dataset.activePages.split(',')
                : [page];
            const isCurrentRoute = url.origin === window.location.origin
                && activePages.includes(currentPage);
            const isCurrentAnchor = isCurrentRoute && url.hash && url.hash === window.location.hash;
            const isCurrent = isCurrentAnchor || (isCurrentRoute && !url.hash);

            if (isCurrent) {
                link.classList.add('active');
                link.setAttribute('aria-current', 'page');
            } else {
                link.classList.remove('active');
                link.removeAttribute('aria-current');
            }
        });
    };

    const markVisitedLinks = () => {
        document.querySelectorAll('a[href]').forEach((link) => {
            const page = pageForLink(link);
            if (!page || !visitedPages.includes(page)) {
                return;
            }

            link.classList.add('was-visited');
            link.querySelector('.visited-indicator')?.remove();
        });
    };

    markVisitedLinks();
    markCurrentArea();

    const initializeHomeScrollSpy = () => {
        const nav = document.querySelector('.nav-links');
        const hero = document.querySelector('.hero');
        if (!nav || !hero || !document.querySelector('#how-it-works')) {
            return null;
        }

        const items = [...nav.querySelectorAll('a[href]')].flatMap((link) => {
            const url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin) {
                return [];
            }

            const page = url.pathname.split('/').pop();
            const section = url.hash
                ? document.getElementById(decodeURIComponent(url.hash.slice(1)))
                : page === 'index.php'
                    ? hero
                    : null;

            return section ? [{ link, section }] : [];
        });

        if (!items.length) {
            return null;
        }

        const setActiveItem = (activeItem) => {
            items.forEach((item) => {
                const isActive = item === activeItem;
                item.link.classList.toggle('active', isActive);
                if (isActive) {
                    item.link.setAttribute(
                        'aria-current',
                        item.section === hero ? 'page' : 'location'
                    );
                } else {
                    item.link.removeAttribute('aria-current');
                }
            });
        };

        let pendingItem = null;
        let pendingDirection = 0;
        let previousScrollY = window.scrollY;

        const updateActiveItem = () => {
            const headerHeight = document.querySelector('header')?.offsetHeight || 0;
            const marker = headerHeight + 40;
            const activationLine = marker + 2;
            const currentScrollY = window.scrollY;

            if (pendingItem) {
                const bounds = pendingItem.section.getBoundingClientRect();
                const reachedSection = bounds.top <= activationLine && bounds.bottom > activationLine;
                const movedAway = pendingDirection > 0
                    ? currentScrollY < previousScrollY
                    : pendingDirection < 0 && currentScrollY > previousScrollY;
                const passedSection = pendingDirection > 0
                    ? bounds.bottom <= activationLine
                    : pendingDirection < 0 && bounds.top >= activationLine;

                if (reachedSection || movedAway || passedSection) {
                    pendingItem = null;
                    pendingDirection = 0;
                } else {
                    previousScrollY = currentScrollY;
                    setActiveItem(pendingItem);
                    return;
                }
            }

            let activeItem = items[0];

            items.forEach((item) => {
                const bounds = item.section.getBoundingClientRect();
                if (bounds.top <= activationLine) {
                    activeItem = item;
                }
                if (bounds.top <= activationLine && bounds.bottom > activationLine) {
                    activeItem = item;
                }
            });

            previousScrollY = currentScrollY;
            setActiveItem(activeItem);
        };

        let observer;
        const observeSections = () => {
            observer?.disconnect();
            const headerHeight = document.querySelector('header')?.offsetHeight || 0;
            const marker = Math.min(headerHeight + 40, window.innerHeight - 8);
            const bottomInset = Math.max(0, window.innerHeight - marker);

            if ('IntersectionObserver' in window) {
                observer = new IntersectionObserver(updateActiveItem, {
                    rootMargin: `-${headerHeight}px 0px -${bottomInset}px 0px`,
                    threshold: 0,
                });
                items.forEach(({ section }) => observer.observe(section));
            }
            updateActiveItem();
        };

        const queueUpdate = updateActiveItem;
        const cancelPendingNavigation = () => {
            if (!pendingItem) {
                return;
            }
            pendingItem = null;
            pendingDirection = 0;
            updateActiveItem();
        };

        observeSections();
        window.addEventListener('scroll', queueUpdate, { passive: true });
        window.addEventListener('resize', observeSections);
        window.addEventListener('hashchange', queueUpdate);
        window.addEventListener('wheel', cancelPendingNavigation, { passive: true });
        window.addEventListener('touchstart', cancelPendingNavigation, { passive: true });
        window.addEventListener('pointerdown', cancelPendingNavigation, { passive: true });
        document.addEventListener('keydown', (event) => {
            const scrollKeys = ['ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Home', 'End', ' '];
            const target = event.target;
            if (
                scrollKeys.includes(event.key)
                && !(target instanceof HTMLInputElement)
                && !(target instanceof HTMLTextAreaElement)
                && !(target instanceof HTMLSelectElement)
                && !(target instanceof HTMLElement && target.isContentEditable)
            ) {
                cancelPendingNavigation();
            }
        });

        return {
            activateLink(link) {
                const item = items.find((candidate) => candidate.link === link);
                if (!item) {
                    return false;
                }
                const headerHeight = document.querySelector('header')?.offsetHeight || 0;
                const marker = headerHeight + 40;
                const bounds = item.section.getBoundingClientRect();
                pendingDirection = bounds.top > marker
                    ? 1
                    : bounds.bottom < marker
                        ? -1
                        : 0;
                pendingItem = item;
                previousScrollY = window.scrollY;
                setActiveItem(item);
                return true;
            },
        };
    };

    const homeScrollSpy = initializeHomeScrollSpy();

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const link = event.target.closest('a[href]');
        if (!link) {
            return;
        }

        homeScrollSpy?.activateLink(link);

        const page = pageForLink(link);
        if (!page) {
            if (link.getAttribute('href') === '/auth/logout.php') {
                try {
                    sessionStorage.removeItem(visitedKey);
                } catch (error) {
                    console.warn('Workflow visit history could not be cleared.', error);
                }
            }
            return;
        }

        visitedPages = [...new Set([...visitedPages, page])];
        try {
            sessionStorage.setItem(visitedKey, JSON.stringify(visitedPages));
        } catch (error) {
            console.warn('Workflow visit history could not be saved for this browser session.', error);
        }
    });

    document.querySelector('.auth-form')?.addEventListener('submit', () => {
        try {
            sessionStorage.removeItem(visitedKey);
        } catch (error) {
            console.warn('Workflow visit history could not be cleared before sign in.', error);
        }
    });

    const bookingForm = document.querySelector('[data-booking-form]');
    const eventSelect = bookingForm?.querySelector('[name="event_id"]');
    const bookingDate = bookingForm?.querySelector('[name="booking_date"]');

    if (eventSelect && bookingDate) {
        eventSelect.addEventListener('change', () => {
            const selectedDate = eventSelect.selectedOptions[0]?.dataset.eventDate;
            if (selectedDate) {
                bookingDate.value = selectedDate;
            }
        });
    }

    const createEventPanel = document.querySelector('#create-event.create-event-panel');
    const openEventFormButton = document.querySelector('[data-open-event-form]');

    if (createEventPanel && openEventFormButton) {
        const revealEventForm = (shouldScroll = true) => {
            createEventPanel.hidden = false;
            openEventFormButton.setAttribute('aria-expanded', 'true');

            if (shouldScroll) {
                createEventPanel.scrollIntoView({
                    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                        ? 'auto'
                        : 'smooth',
                    block: 'start',
                });
                createEventPanel.focus({ preventScroll: true });
            }
        };

        openEventFormButton.addEventListener('click', () => revealEventForm());
        if (window.location.hash === '#create-event') {
            revealEventForm();
        }
    }

    const servicePicker = document.querySelector('[data-event-service-picker]');
    const closeServicePickerButton = servicePicker?.querySelector('[data-close-service-picker]');
    const eventCreateForm = document.querySelector('[data-event-create-form]');
    let activeSelectedServices = document.querySelector('[data-selected-event-services]');

    if (servicePicker && activeSelectedServices) {
        const pickerList = servicePicker.querySelector('[data-event-service-picker-list]');
        const options = [...servicePicker.querySelectorAll('[data-service-option]')];
        const searchInput = servicePicker.querySelector('[data-picker-search]');
        const sortSelect = servicePicker.querySelector('[data-picker-sort]');
        const sortDirBtn = servicePicker.querySelector('[data-picker-sort-dir]');
        const visibleCountEl = servicePicker.querySelector('[data-picker-visible-count]');
        const emptyMessage = servicePicker.querySelector('[data-picker-empty]');
        let pickerPriceDir = 'asc';
        const pickerCountOutput = servicePicker.querySelector('[data-picker-selection-count]');
        const pickerTotalOutput = servicePicker.querySelector('[data-picker-selection-total]');
        const currency = new Intl.NumberFormat('en-PH', {
            style: 'currency',
            currency: 'PHP',
        });

        const selectedIdsFor = (container) => new Set(
            [...(container?.querySelectorAll('[data-selected-service]') || [])]
                .map((row) => row.dataset.selectedService)
        );

        const updateSummary = (container = activeSelectedServices) => {
            if (!container) {
                return;
            }
            const scope = container.closest('.event-editor-services') || document;
            const rows = [...container.querySelectorAll('[data-selected-service]')];
            const total = rows.reduce(
                (sum, row) => sum + (Number.parseFloat(row.dataset.price) || 0),
                0
            );
            const emptyEl = scope.querySelector('[data-create-services-empty]');
            const editAddedServices = scope.matches('[data-edit-added-services]')
                ? scope
                : scope.querySelector('[data-edit-added-services]');
            const countOutput = scope.querySelector('[data-selected-service-count]');
            const totalOutput = scope.querySelector('[data-selected-service-total]');

            if (emptyEl) {
                emptyEl.hidden = rows.length > 0;
            }
            if (editAddedServices) {
                editAddedServices.hidden = rows.length === 0;
            }
            if (countOutput) {
                countOutput.textContent = `${rows.length} selected`;
            }
            if (totalOutput) {
                totalOutput.textContent = `₱${total.toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                })}`;
            }

            if (container === activeSelectedServices) {
                if (pickerCountOutput) {
                    pickerCountOutput.textContent = `${rows.length} selected`;
                }
                if (pickerTotalOutput) {
                    pickerTotalOutput.textContent = currency.format(total);
                }
                const activeIds = selectedIdsFor(container);
                servicePicker.querySelectorAll('[data-service-option]').forEach((option) => {
                    const button = option.querySelector('[data-select-event-service]');
                    const alreadyBooked = option.dataset.alreadyBooked === '1';
                    const isSelected = activeIds.has(option.dataset.listingId);
                    if (button) {
                        button.disabled = alreadyBooked || isSelected;
                        button.textContent = alreadyBooked ? 'Already added' : (isSelected ? 'Added' : 'Add');
                    }
                });
            }
        };

        const filterOptions = () => {
            const search = searchInput?.value.trim().toLocaleLowerCase() || '';
            const sortBy = sortSelect?.value || '';
            let visibleCount = 0;

            if (sortDirBtn) {
                sortDirBtn.hidden = sortBy !== 'price';
                const label = pickerPriceDir === 'desc' ? 'Price: high to low' : 'Price: low to high';
                sortDirBtn.setAttribute('aria-label', label);
                sortDirBtn.setAttribute('title', label);
                sortDirBtn.innerHTML = pickerPriceDir === 'desc'
                    ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12l7 7 7-7"/></svg>'
                    : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>';
            }

            if (pickerList && sortBy) {
                const sorted = [...options].sort((a, b) => {
                    if (sortBy === 'location') {
                        const la = a.dataset.location || 'zzz';
                        const lb = b.dataset.location || 'zzz';
                        return la.localeCompare(lb);
                    }
                    const pa = Number.parseFloat(a.dataset.price || '0') || 0;
                    const pb = Number.parseFloat(b.dataset.price || '0') || 0;
                    return pickerPriceDir === 'desc' ? pb - pa : pa - pb;
                });
                sorted.forEach((opt) => pickerList.append(opt));
                if (emptyMessage) {
                    pickerList.append(emptyMessage);
                }
            }

            options.forEach((option) => {
                const matches = !search || option.dataset.search.includes(search);
                option.hidden = !matches;
                visibleCount += Number(matches);
            });
            if (visibleCountEl) {
                visibleCountEl.textContent = `${visibleCount} service${visibleCount === 1 ? '' : 's'}`;
            }
            if (emptyMessage) {
                emptyMessage.hidden = visibleCount > 0;
            }
        };

        const addService = (option) => {
            const listingId = option.dataset.listingId;
            if (!listingId || !activeSelectedServices || selectedIdsFor(activeSelectedServices).has(listingId)) {
                return;
            }

            const namePrefix = activeSelectedServices.dataset.servicesNamePrefix || 'services';
            const name = option.querySelector('h4')?.textContent.trim() || 'Selected service';
            const provider = option.querySelector('.event-service-option > div p')?.textContent.trim() || '';
            const price = Number.parseFloat(option.dataset.price) || 0;
            const row = document.createElement('article');
            row.className = 'event-service-row';
            row.dataset.selectedService = listingId;
            row.dataset.price = String(price);

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = `${namePrefix}[${listingId}][listing_id]`;
            input.value = listingId;

            const details = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = name;
            const providerPrice = document.createElement('span');
            providerPrice.textContent = `${provider} · ${currency.format(price)}`;
            const noteLabel = document.createElement('label');
            noteLabel.className = 'event-service-note';
            noteLabel.textContent = 'Note for provider';
            const note = document.createElement('textarea');
            note.name = `${namePrefix}[${listingId}][booking_notes]`;
            note.rows = 2;
            note.maxLength = 5000;
            noteLabel.append(note);
            details.append(title, providerPrice, noteLabel);

            const remove = document.createElement('button');
            remove.className = 'btn btn-outline event-service-remove';
            remove.type = 'button';
            remove.setAttribute('aria-label', `Remove ${name}`);
            remove.dataset.removeSelectedService = '';
            remove.textContent = '×';
            row.append(input, details, remove);
            activeSelectedServices.append(row);
            updateSummary(activeSelectedServices);
        };

        document.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) {
                return;
            }
            const openBtn = event.target.closest('[data-open-service-picker]');
            if (openBtn) {
                const scope = openBtn.closest('.event-editor-services') || document;
                const container = scope.querySelector('[data-selected-event-services]');
                if (container) {
                    activeSelectedServices = container;
                    updateSummary(activeSelectedServices);
                }
                if (!servicePicker.open) {
                    servicePicker.showModal();
                }
                return;
            }

            const removeButton = event.target.closest('[data-remove-selected-service]');
            if (removeButton) {
                const container = removeButton.closest('[data-selected-event-services]');
                removeButton.closest('[data-selected-service]')?.remove();
                if (container) {
                    updateSummary(container);
                }
            }
        });

        closeServicePickerButton?.addEventListener('click', () => servicePicker.close());
        servicePicker.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) {
                return;
            }
            const addButton = event.target.closest('[data-select-event-service]');
            if (addButton) {
                const option = addButton.closest('[data-service-option]');
                if (option) {
                    addService(option);
                }
            }
        });
        searchInput?.addEventListener('input', filterOptions);
        sortSelect?.addEventListener('change', filterOptions);
        sortDirBtn?.addEventListener('click', () => {
            pickerPriceDir = pickerPriceDir === 'asc' ? 'desc' : 'asc';
            filterOptions();
        });
        document.querySelectorAll('[data-selected-event-services]').forEach((container) => {
            updateSummary(container);
        });
        filterOptions();

        const multiEventList = document.querySelector('[data-multi-event-list]');
        const multiEventTabs = document.querySelector('[data-multi-event-tabs]');
        if (multiEventList && eventCreateForm) {
            const submitButton = document.querySelector('[data-create-events-submit]');
            let activeCard = multiEventList.querySelector('[data-event-card]');
            let nextEventIndex = Math.max(
                0,
                ...[...multiEventList.querySelectorAll('[data-event-card]')].map(
                    (card) => Number.parseInt(card.dataset.eventIndex || '0', 10) + 1
                )
            );

            const renderTabs = (cards) => {
                if (!multiEventTabs) {
                    return;
                }
                const addBtn = multiEventTabs.querySelector('[data-add-event-card]');
                multiEventTabs.querySelectorAll('[data-event-tab]').forEach((tab) => tab.remove());

                cards.forEach((card, idx) => {
                    const nameInput = card.querySelector('input[name$="[event_name]"]');
                    const typedName = nameInput?.value.trim() || '';
                    const isActive = card === activeCard;

                    const tab = document.createElement('button');
                    tab.type = 'button';
                    tab.setAttribute('role', 'tab');
                    tab.className = `multi-event-tab${isActive ? ' is-active' : ''}`;
                    tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                    tab.dataset.eventTab = '';
                    tab.dataset.eventIndex = card.dataset.eventIndex || String(idx);

                    const dot = document.createElement('span');
                    dot.className = 'multi-event-dot';
                    dot.setAttribute('aria-hidden', 'true');

                    const label = document.createElement('span');
                    label.className = 'multi-event-tab-label';
                    label.textContent = typedName || `Event ${idx + 1}`;

                    tab.append(dot, label);
                    if (addBtn) {
                        multiEventTabs.insertBefore(tab, addBtn);
                    } else {
                        multiEventTabs.append(tab);
                    }
                });
            };

            const setActiveCard = (targetCard) => {
                const cards = [...multiEventList.querySelectorAll('[data-event-card]')];
                if (!cards.length) {
                    return;
                }
                activeCard = cards.includes(targetCard) ? targetCard : cards[0];
                cards.forEach((card) => {
                    card.hidden = card !== activeCard;
                });
                renderTabs(cards);
            };

            const syncMultiEventUi = () => {
                const cards = [...multiEventList.querySelectorAll('[data-event-card]')];
                const total = cards.length;
                if (!activeCard || !cards.includes(activeCard)) {
                    activeCard = cards[0] || null;
                }
                cards.forEach((card, idx) => {
                    const title = card.querySelector('[data-event-card-title]');
                    if (title) {
                        title.textContent = `Event ${idx + 1}`;
                    }
                    const removeBtn = card.querySelector('[data-remove-event]');
                    if (removeBtn) {
                        removeBtn.hidden = total <= 1;
                    }
                    card.hidden = card !== activeCard;
                });
                if (submitButton) {
                    submitButton.textContent = total === 1 ? 'Create event' : `Create ${total} events`;
                }
                renderTabs(cards);
            };

            const reindexEventCard = (card, newIdx) => {
                const oldIdx = card.dataset.eventIndex || '0';
                const oldPrefix = `events[${oldIdx}]`;
                const newPrefix = `events[${newIdx}]`;
                const oldIdPrefix = `event_${oldIdx}_`;
                const newIdPrefix = `event_${newIdx}_`;

                card.dataset.eventIndex = String(newIdx);
                card.querySelectorAll('[name]').forEach((el) => {
                    const name = el.getAttribute('name');
                    if (name && name.startsWith(oldPrefix)) {
                        el.setAttribute('name', newPrefix + name.slice(oldPrefix.length));
                    }
                });
                card.querySelectorAll('[id]').forEach((el) => {
                    const id = el.getAttribute('id');
                    if (id && id.startsWith(oldIdPrefix)) {
                        el.setAttribute('id', newIdPrefix + id.slice(oldIdPrefix.length));
                    }
                });
                card.querySelectorAll('label[for]').forEach((el) => {
                    const htmlFor = el.getAttribute('for');
                    if (htmlFor && htmlFor.startsWith(oldIdPrefix)) {
                        el.setAttribute('for', newIdPrefix + htmlFor.slice(oldIdPrefix.length));
                    }
                });
                const servicesContainer = card.querySelector('[data-selected-event-services]');
                if (servicesContainer) {
                    servicesContainer.dataset.servicesNamePrefix = `${newPrefix}[services]`;
                }
            };

            const resetCardFields = (card) => {
                card.querySelectorAll('input[type="text"], input[type="date"], textarea').forEach((el) => {
                    el.value = '';
                });
                card.querySelectorAll('input[type="number"]').forEach((el) => {
                    el.value = '1';
                });
                card.querySelectorAll('select').forEach((el) => {
                    el.selectedIndex = 0;
                });
                card.querySelectorAll('input[type="radio"][value="private"]').forEach((el) => {
                    el.checked = true;
                });
                card.querySelectorAll('input[type="checkbox"]').forEach((el) => {
                    el.checked = false;
                });
                const approvalToggle = card.querySelector('[data-approval-toggle]');
                if (approvalToggle) {
                    approvalToggle.hidden = true;
                }
                const servicesContainer = card.querySelector('[data-selected-event-services]');
                if (servicesContainer) {
                    servicesContainer.innerHTML = '';
                    updateSummary(servicesContainer);
                }
            };

            const addEventCard = (sourceCard = null) => {
                const templateCard = sourceCard || multiEventList.querySelector('[data-event-card]');
                if (!templateCard) {
                    return;
                }
                const clone = templateCard.cloneNode(true);
                const newIdx = nextEventIndex++;
                reindexEventCard(clone, newIdx);

                if (sourceCard) {
                    // Copy select value and textarea values explicitly after cloneNode
                    const srcSelect = sourceCard.querySelector('[data-event-type-select]');
                    const dstSelect = clone.querySelector('[data-event-type-select]');
                    if (srcSelect && dstSelect) {
                        dstSelect.value = srcSelect.value;
                    }
                    const srcTextareas = [...sourceCard.querySelectorAll('textarea')];
                    const dstTextareas = [...clone.querySelectorAll('textarea')];
                    srcTextareas.forEach((ta, i) => {
                        if (dstTextareas[i]) {
                            dstTextareas[i].value = ta.value;
                        }
                    });
                    sourceCard.after(clone);
                } else {
                    resetCardFields(clone);
                    multiEventList.append(clone);
                }

                activeCard = clone;
                syncMultiEventUi();
                window.initSaloPickers?.(clone);
                const servicesContainer = clone.querySelector('[data-selected-event-services]');
                if (servicesContainer) {
                    updateSummary(servicesContainer);
                }
                clone.querySelector('input[type="text"]')?.focus({ preventScroll: true });
            };

            document.addEventListener('click', (event) => {
                if (!(event.target instanceof Element)) {
                    return;
                }
                const tabBtn = event.target.closest('[data-event-tab]');
                if (tabBtn) {
                    const idx = tabBtn.dataset.eventIndex;
                    const targetCard = multiEventList.querySelector(`[data-event-card][data-event-index="${idx}"]`);
                    if (targetCard) {
                        setActiveCard(targetCard);
                    }
                    return;
                }
                if (event.target.closest('[data-add-event-card]')) {
                    addEventCard(null);
                    return;
                }
                const dupBtn = event.target.closest('[data-duplicate-event]');
                if (dupBtn) {
                    const card = dupBtn.closest('[data-event-card]');
                    if (card) {
                        addEventCard(card);
                    }
                    return;
                }
                const remBtn = event.target.closest('[data-remove-event]');
                if (remBtn) {
                    const cards = [...multiEventList.querySelectorAll('[data-event-card]')];
                    if (cards.length <= 1) {
                        return;
                    }
                    const removing = remBtn.closest('[data-event-card]');
                    const removingIdx = cards.indexOf(removing);
                    removing?.remove();
                    const remaining = [...multiEventList.querySelectorAll('[data-event-card]')];
                    activeCard = remaining[Math.max(0, removingIdx - 1)] || remaining[0] || null;
                    syncMultiEventUi();
                }
            });

            multiEventList.addEventListener('input', (event) => {
                if (!(event.target instanceof HTMLInputElement)) {
                    return;
                }
                if (!event.target.matches('input[name$="[event_name]"]')) {
                    return;
                }
                const card = event.target.closest('[data-event-card]');
                if (!card || !multiEventTabs) {
                    return;
                }
                const cards = [...multiEventList.querySelectorAll('[data-event-card]')];
                const idx = cards.indexOf(card);
                const tabLabel = multiEventTabs.querySelector(
                    `[data-event-tab][data-event-index="${card.dataset.eventIndex}"] .multi-event-tab-label`
                );
                if (tabLabel) {
                    tabLabel.textContent = event.target.value.trim() || `Event ${idx + 1}`;
                }
            });

            // Switch to any inactive card with invalid fields before browser validation
            submitButton?.addEventListener('click', (event) => {
                const cards = [...multiEventList.querySelectorAll('[data-event-card]')];
                for (const card of cards) {
                    const invalidField = [...card.querySelectorAll('input, select, textarea')]
                        .find((el) => !el.checkValidity());
                    if (invalidField) {
                        if (card !== activeCard) {
                            event.preventDefault();
                            setActiveCard(card);
                            invalidField.reportValidity();
                        }
                        break;
                    }
                }
            });

            syncMultiEventUi();
        }
    }

    document.querySelectorAll('dialog.confirm-dialog').forEach((dialog) => {
        if (dialog.parentElement !== document.body) {
            document.body.append(dialog);
        }
        dialog.addEventListener('close', () => {
            document.body.style.overflow = dialog.__prevOverflow || '';
            dialog.__lastTrigger?.focus();
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });
    });

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const openButton = event.target.closest('[data-open-dialog]');
        if (openButton) {
            const dialog = document.querySelector(openButton.dataset.openDialog);
            if (dialog instanceof HTMLDialogElement && !dialog.open) {
                if (dialog.parentElement !== document.body) {
                    document.body.append(dialog);
                }
                dialog.__lastTrigger = openButton;
                dialog.__prevOverflow = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
                dialog.showModal();
                const firstFocus = dialog.querySelector('button, a[href], input, select, textarea');
                firstFocus?.focus();
            }
            return;
        }
        const closeButton = event.target.closest('[data-close-dialog]');
        const dialog = closeButton?.closest('dialog');
        if (dialog instanceof HTMLDialogElement) {
            dialog.close();
            return;
        }
        const editToggle = event.target.closest('[data-toggle-edit]');
        if (editToggle) {
            const target = document.querySelector(editToggle.dataset.toggleEdit);
            if (target) {
                const willOpen = target.hidden;
                target.hidden = !willOpen;
                editToggle.setAttribute('aria-expanded', String(willOpen));
            }
        }

        const editServiceTrigger = event.target.closest('[data-edit-service-trigger]');
        if (editServiceTrigger) {
            const modal = document.querySelector('[data-edit-service-modal]');
            if (modal instanceof HTMLDialogElement && !modal.open) {
                const {
                    bookingId = '',
                    eventId = '',
                    listingName = '',
                    businessName = '',
                    bookingStatus = '',
                    bookingNotes = '',
                    startTime = '',
                    endTime = '',
                    replaceHref = '#',
                } = editServiceTrigger.dataset;

                const summary = modal.querySelector('[data-edit-service-summary]');
                const eventInput = modal.querySelector('[data-edit-service-event-id]');
                const bookingInput = modal.querySelector('[data-edit-service-booking-id]');
                const removeBookingInput = modal.querySelector('[data-edit-service-remove-booking-id]');
                const startTimeField = modal.querySelector('[data-edit-service-start-time]');
                const endTimeField = modal.querySelector('[data-edit-service-end-time]');
                const noteField = modal.querySelector('[data-edit-service-note]');
                const reapproveHint = modal.querySelector('[data-edit-service-reapprove]');
                const replaceLink = modal.querySelector('[data-edit-service-replace]');
                const secondaryActions = modal.querySelector('[data-edit-service-secondary]');
                const removeConfirm = modal.querySelector('[data-edit-service-remove-confirm]');

                if (summary) {
                    summary.textContent = businessName ? `${listingName} · ${businessName}` : listingName;
                }
                if (eventInput) {
                    eventInput.value = eventId;
                }
                if (bookingInput) {
                    bookingInput.value = bookingId;
                }
                if (removeBookingInput) {
                    removeBookingInput.value = bookingId;
                }
                if (startTimeField) {
                    startTimeField.value = startTime;
                }
                if (endTimeField) {
                    endTimeField.value = endTime;
                }
                if (noteField) {
                    noteField.value = bookingNotes;
                }
                if (reapproveHint) {
                    reapproveHint.hidden = bookingStatus !== 'confirmed';
                }
                if (replaceLink) {
                    replaceLink.setAttribute('href', replaceHref);
                }
                if (secondaryActions) {
                    secondaryActions.hidden = false;
                }
                if (removeConfirm) {
                    removeConfirm.hidden = true;
                }

                if (modal.parentElement !== document.body) {
                    document.body.append(modal);
                }
                modal.__lastTrigger = editServiceTrigger;
                modal.__prevOverflow = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
                modal.showModal();
                noteField?.focus();
            }
            return;
        }

        const removeOpenBtn = event.target.closest('[data-edit-service-remove-open]');
        if (removeOpenBtn) {
            const modal = removeOpenBtn.closest('[data-edit-service-modal]');
            const secondaryActions = modal?.querySelector('[data-edit-service-secondary]');
            const removeConfirm = modal?.querySelector('[data-edit-service-remove-confirm]');
            if (secondaryActions) {
                secondaryActions.hidden = true;
            }
            if (removeConfirm) {
                removeConfirm.hidden = false;
                removeConfirm.querySelector('button[type="button"]')?.focus();
            }
            return;
        }

        const removeCancelBtn = event.target.closest('[data-edit-service-remove-cancel]');
        if (removeCancelBtn) {
            const modal = removeCancelBtn.closest('[data-edit-service-modal]');
            const secondaryActions = modal?.querySelector('[data-edit-service-secondary]');
            const removeConfirm = modal?.querySelector('[data-edit-service-remove-confirm]');
            if (removeConfirm) {
                removeConfirm.hidden = true;
            }
            if (secondaryActions) {
                secondaryActions.hidden = false;
                secondaryActions.querySelector('[data-edit-service-remove-open]')?.focus();
            }
            return;
        }
    });

    const celebration = document.querySelector('[data-celebration]')?.dataset.celebration;
    if (
        ['event-created', 'event-joined'].includes(celebration)
        && !window.matchMedia('(prefers-reduced-motion: reduce)').matches
    ) {
        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d');
        if (context) {
            const colors = ['--wine', '--wine-dark', '--cream']
                .map((token) => getComputedStyle(document.documentElement).getPropertyValue(token).trim())
                .filter(Boolean);
            colors.push('#f3e7e5', '#8a6258');
            canvas.setAttribute('aria-hidden', 'true');
            canvas.className = 'celebration-confetti';
            document.body.append(canvas);

            const pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
            const width = window.innerWidth;
            const height = Math.min(window.innerHeight, 420);
            canvas.width = width * pixelRatio;
            canvas.height = height * pixelRatio;
            canvas.style.width = `${width}px`;
            canvas.style.height = `${height}px`;
            context.scale(pixelRatio, pixelRatio);

            const particles = Array.from({ length: 42 }, () => ({
                x: Math.random() * width,
                y: -Math.random() * height * 0.35,
                size: 4 + Math.random() * 5,
                velocityY: 2 + Math.random() * 3,
                velocityX: (Math.random() - 0.5) * 2.4,
                rotation: Math.random() * Math.PI,
                spin: (Math.random() - 0.5) * 0.16,
                color: colors[Math.floor(Math.random() * colors.length)],
            }));
            const startedAt = performance.now();

            const animateConfetti = (now) => {
                const elapsed = now - startedAt;
                context.clearRect(0, 0, width, height);
                particles.forEach((particle) => {
                    particle.x += particle.velocityX;
                    particle.y += particle.velocityY;
                    particle.rotation += particle.spin;
                    context.save();
                    context.translate(particle.x, particle.y);
                    context.rotate(particle.rotation);
                    context.fillStyle = particle.color;
                    context.fillRect(-particle.size / 2, -particle.size / 2, particle.size, particle.size * 0.65);
                    context.restore();
                });

                if (elapsed < 1100) {
                    requestAnimationFrame(animateConfetti);
                } else {
                    canvas.remove();
                }
            };

            requestAnimationFrame(animateConfetti);
        }
    }

    const initCustomerDrawer = () => {
        const menuToggles = [...document.querySelectorAll(
            '.customer-menu-toggle, .customer-profile-toggle'
        )];
        const drawer = document.querySelector('.customer-drawer');
        const drawerOverlay = document.querySelector('.customer-drawer-overlay');
        const drawerClose = document.querySelector('.customer-drawer-close');

        if (!menuToggles.length || !drawer || !drawerOverlay || !drawerClose || drawer.dataset.initialized === '1') {
            return;
        }
        drawer.dataset.initialized = '1';
        if (drawerOverlay.parentElement !== document.body) {
            document.body.append(drawerOverlay);
        }
        if (drawer.parentElement !== document.body) {
            document.body.append(drawer);
        }
        let previousBodyOverflow = '';
        let backgroundElements = [];
        let lastMenuToggle = menuToggles[0];

        const setDrawerOpen = (isOpen, trigger = lastMenuToggle) => {
            if (isOpen) {
                lastMenuToggle = trigger;
            }
            menuToggles.forEach((toggle) => {
                toggle.setAttribute('aria-expanded', String(isOpen));
                toggle.setAttribute(
                    'aria-label',
                    isOpen ? toggle.dataset.closeLabel : toggle.dataset.openLabel
                );
            });
            drawer.setAttribute('aria-hidden', String(!isOpen));
            drawerOverlay.setAttribute('aria-hidden', String(!isOpen));

            if (isOpen) {
                drawer.removeAttribute('inert');
                previousBodyOverflow = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
                backgroundElements = [...document.body.children].filter(
                    (element) => element !== drawer && element !== drawerOverlay
                );
                backgroundElements.forEach((element) => element.setAttribute('inert', ''));
                document.body.classList.add('customer-drawer-open');
                drawerClose.focus();
                return;
            }

            drawer.setAttribute('inert', '');
            backgroundElements.forEach((element) => element.removeAttribute('inert'));
            backgroundElements = [];
            document.body.classList.remove('customer-drawer-open');
            document.body.style.overflow = previousBodyOverflow;
            lastMenuToggle.focus();
        };

        menuToggles.forEach((toggle) => {
            toggle.addEventListener('click', () => {
                const isOpen = document.body.classList.contains('customer-drawer-open');
                setDrawerOpen(!isOpen, toggle);
            });
        });
        drawerClose.addEventListener('click', () => setDrawerOpen(false));
        drawerOverlay.addEventListener('click', () => setDrawerOpen(false));
        drawer.querySelectorAll('a[href]').forEach((link) => {
            link.addEventListener('click', () => setDrawerOpen(false));
        });

        document.addEventListener('keydown', (event) => {
            if (!document.body.classList.contains('customer-drawer-open')) {
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                setDrawerOpen(false);
                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            const focusable = [...drawer.querySelectorAll(
                'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'
            )].filter((element) => !element.hasAttribute('inert'));
            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (!first || !last) {
                event.preventDefault();
            } else if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });
    };
    window.initSaloCustomerDrawer = initCustomerDrawer;
    initCustomerDrawer();

    const serviceRail = document.querySelector('[data-service-rail]');
    const serviceScrollButtons = document.querySelectorAll('[data-service-scroll]');

    if (serviceRail && serviceScrollButtons.length) {
        const updateServiceScrollButtons = () => {
            const maxScroll = serviceRail.scrollWidth - serviceRail.clientWidth;
            serviceScrollButtons.forEach((button) => {
                const direction = button.dataset.serviceScroll;
                button.disabled = direction === 'previous'
                    ? serviceRail.scrollLeft <= 1
                    : serviceRail.scrollLeft >= maxScroll - 1;
            });
        };

        serviceScrollButtons.forEach((button) => {
            button.addEventListener('click', () => {
                const firstCard = serviceRail.querySelector('.listing-card');
                if (!firstCard) {
                    return;
                }

                const styles = getComputedStyle(serviceRail);
                const gap = Number.parseFloat(styles.columnGap) || 0;
                const distance = firstCard.getBoundingClientRect().width + gap;
                serviceRail.scrollBy({
                    left: button.dataset.serviceScroll === 'next' ? distance : -distance,
                    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                        ? 'auto'
                        : 'smooth',
                });
            });
        });

        serviceRail.addEventListener('scroll', updateServiceScrollButtons, { passive: true });
        window.addEventListener('resize', updateServiceScrollButtons);
        window.syncSaloServiceRail = updateServiceScrollButtons;
        updateServiceScrollButtons();
    }

    const dirtyForms = [...document.querySelectorAll('form[data-dirty-form]')];
    const formState = (form) => JSON.stringify([...form.elements]
        .filter((element) => Boolean(element.name))
        .map((element) => {
            if (element instanceof HTMLInputElement && ['checkbox', 'radio'].includes(element.type)) {
                return [element.name, element.type, element.checked];
            }
            if (element instanceof HTMLSelectElement && element.multiple) {
                return [element.name, [...element.selectedOptions].map((option) => option.value)];
            }
            return [element.name, element.value];
        }));
    const initialFormStates = new Map(dirtyForms.map((form) => [form, formState(form)]));
    let formSubmitting = false;

    dirtyForms.forEach((form) => {
        form.addEventListener('submit', () => {
            formSubmitting = true;
        });
    });

    window.addEventListener('beforeunload', (event) => {
        const hasUnsavedChanges = dirtyForms.some((form) => {
            if (form.closest('[hidden]') || form.offsetParent === null) {
                return false;
            }
            return formState(form) !== initialFormStates.get(form);
        });
        if (hasUnsavedChanges && !formSubmitting) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    // Event type -> default visibility & approval checkbox toggle (scoped per event card or edit form)
    const syncApprovalVisibilityForScope = (scope) => {
        const visibilityGroup = scope?.querySelector('[data-visibility-group]');
        const approvalToggle = scope?.querySelector('[data-approval-toggle]');
        if (!visibilityGroup) {
            return;
        }
        const visibilityRadios = [...visibilityGroup.querySelectorAll('input[type="radio"]')];
        const selected = visibilityRadios.find((r) => r.checked)?.value || 'private';
        if (approvalToggle) {
            approvalToggle.hidden = selected !== 'open';
        }
    };

    document.querySelectorAll('[data-event-card]').forEach(syncApprovalVisibilityForScope);
    if (!document.querySelector('[data-event-card]')) {
        syncApprovalVisibilityForScope(document.querySelector('[data-event-create-form]'));
    }

    document.addEventListener('change', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const scope = event.target.closest('[data-event-card]') || event.target.closest('[data-event-create-form]');
        if (!scope) {
            return;
        }
        if (event.target.matches('[data-visibility-group] input[type="radio"]')) {
            syncApprovalVisibilityForScope(scope);
            return;
        }
        if (event.target.matches('[data-event-type-select]') && event.target instanceof HTMLSelectElement) {
            const def = event.target.selectedOptions[0]?.dataset.defaultVisibility;
            if (def === 'open' || def === 'private') {
                const target = scope.querySelector(`[data-visibility-group] input[type="radio"][value="${def}"]`);
                if (target instanceof HTMLInputElement) {
                    target.checked = true;
                    syncApprovalVisibilityForScope(scope);
                }
            }
        }
    });

    // Copy invite link buttons
    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const copyBtn = event.target.closest('[data-copy-invite]');
        if (!copyBtn) {
            return;
        }
        const relUrl = copyBtn.getAttribute('data-copy-invite') || '';
        const fullUrl = new URL(relUrl, window.location.origin).href;
        const origText = copyBtn.textContent;
        const showCopied = () => {
            copyBtn.textContent = 'Copied!';
            setTimeout(() => {
                copyBtn.textContent = origText;
            }, 1800);
        };
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(fullUrl).then(showCopied).catch(() => {
                window.prompt('Copy this invite link:', fullUrl);
            });
        } else {
            window.prompt('Copy this invite link:', fullUrl);
        }
    });

    // My Events toolbar search
    const eventsToolbar = document.querySelector('[data-events-toolbar]');
    const eventsGrid = document.querySelector('[data-events-grid]');
    if (eventsToolbar && eventsGrid) {
        const searchInput = eventsToolbar.querySelector('[data-events-search]');
        const cards = [...eventsGrid.querySelectorAll('[data-event-card]')];
        const emptyFilterMsg = document.querySelector('[data-events-filter-empty]');

        const filterEvents = () => {
            const q = searchInput?.value.trim().toLowerCase() || '';
            let visible = 0;

            cards.forEach((card) => {
                const show = !q || (card.dataset.name || '').includes(q);
                card.hidden = !show;
                if (show) {
                    visible += 1;
                }
            });

            if (emptyFilterMsg) {
                emptyFilterMsg.hidden = visible > 0 || cards.length === 0;
            }
        };

        searchInput?.addEventListener('input', filterEvents);
        searchInput?.addEventListener('change', filterEvents);
    }

    // Progressive async add-service handler on Explore Services and Service Details
    const serviceFeedback = document.querySelector('[data-service-feedback]');
    const serviceTray = document.querySelector('[data-selected-service-tray]');
    const mainPageEl = document.querySelector('main.dashboard-page');

    const showServiceFeedback = (message, type = 'success', viewEventHref = '') => {
        if (!serviceFeedback) {
            return;
        }
        serviceFeedback.textContent = '';
        const box = document.createElement('div');
        box.className = `flash-message ${type}`;
        box.setAttribute('role', type === 'error' ? 'alert' : 'status');
        box.textContent = message;
        if (viewEventHref && type === 'success') {
            box.append(' ');
            const link = document.createElement('a');
            link.href = viewEventHref;
            link.className = 'view-link';
            link.textContent = 'View event';
            box.append(link);
        }
        serviceFeedback.append(box);
    };

    const syncTrayPadding = () => {
        if (!mainPageEl) {
            return;
        }
        if (serviceTray && !serviceTray.hidden) {
            mainPageEl.classList.add('has-selection-tray');
            mainPageEl.style.paddingBottom = `${serviceTray.offsetHeight + 32}px`;
        } else {
            mainPageEl.classList.remove('has-selection-tray');
            mainPageEl.style.paddingBottom = '';
        }
    };

    syncTrayPadding();
    window.addEventListener('resize', syncTrayPadding);

    const renderServiceTray = (tray, formTemplateData) => {
        if (!serviceTray || !tray) {
            return;
        }
        const itemsWrap = serviceTray.querySelector('[data-tray-items]');
        const totalEl = serviceTray.querySelector('[data-tray-total]');
        if (!itemsWrap || !totalEl) {
            return;
        }

        const hasItems = Array.isArray(tray.items) && tray.items.length > 0;
        serviceTray.hidden = !hasItems;

        itemsWrap.textContent = '';
        const titleStrong = document.createElement('strong');
        titleStrong.textContent = 'Selected for this event ';
        const countBadge = document.createElement('span');
        countBadge.className = 'status-badge status-pending';
        countBadge.dataset.trayCount = '';
        countBadge.textContent = String(tray.count ?? 0);
        titleStrong.append(countBadge);
        itemsWrap.append(titleStrong);

        (tray.items || []).forEach((item) => {
            const chip = document.createElement('span');
            chip.textContent = `${item.listing_name} · ${item.price_formatted} `;
            if (item.unavailable) {
                const unavail = document.createElement('span');
                unavail.className = 'status-badge status-inactive';
                unavail.textContent = 'Unavailable';
                chip.append(unavail, ' ');
            }
            const rmForm = document.createElement('form');
            rmForm.method = 'POST';
            rmForm.action = 'service-selection.php';
            rmForm.className = 'selected-service-remove-form';
            const fields = {
                csrf_token: formTemplateData.csrfToken,
                action: 'remove',
                event_id: formTemplateData.eventId,
                listing_id: String(item.listing_id),
                return_page: formTemplateData.returnPage,
                return_query: formTemplateData.returnQuery,
            };
            Object.entries(fields).forEach(([k, v]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = k;
                input.value = v || '';
                rmForm.append(input);
            });
            const rmBtn = document.createElement('button');
            rmBtn.type = 'submit';
            rmBtn.setAttribute('aria-label', `Remove ${item.listing_name} from selection`);
            rmBtn.textContent = '×';
            rmForm.append(rmBtn);
            chip.append(rmForm);
            itemsWrap.append(chip);
        });

        totalEl.textContent = tray.total_formatted || '₱0.00';
        syncTrayPadding();
    };

    // Shared "Add to event" modal controller (Explore Services, Home, Service Details)
    const initAddToEventModal = () => {
        const addModal = document.querySelector('[data-add-to-event-modal]');
        if (!(addModal instanceof HTMLDialogElement) || addModal.dataset.initialized === '1') {
            return;
        }
        addModal.dataset.initialized = '1';
        if (addModal.parentElement !== document.body) {
            document.body.append(addModal);
        }
        const modalTitle = addModal.querySelector('[data-add-modal-title]');
        const modalError = addModal.querySelector('[data-add-modal-error]');
        const modalForm = addModal.querySelector('[data-add-modal-form]');
        const modalListingInput = addModal.querySelector('[data-add-modal-listing-id]');
        const modalList = addModal.querySelector('[data-add-modal-list]');
        const modalEmpty = addModal.querySelector('[data-add-modal-empty]');
        const modalNoteGroup = addModal.querySelector('[data-add-modal-note-group]');
        const modalSubmit = addModal.querySelector('[data-add-modal-submit]');
        const modalPlanBtn = addModal.querySelector('[data-add-modal-plan-btn]');
        const modalPlanLink = addModal.querySelector('[data-add-modal-plan-link]');
        const modalFooterLink = addModal.querySelector('[data-add-modal-footer-link]');
        const noteTextarea = addModal.querySelector('#add-modal-booking-notes');

        let modalMode = 'add';
        let activeTrigger = null;
        let activeListingId = '';
        let activeListingName = '';

        const setModalError = (msg) => {
            if (!modalError) {
                return;
            }
            modalError.textContent = msg;
            modalError.hidden = !msg;
        };

        const buildPlanUrl = (listingId) => {
            const base = addModal.dataset.planEventUrl || '/customer/events.php#create-event';
            if (!listingId) {
                return base;
            }
            const [pathPart, hashPart] = base.split('#');
            const sep = pathPart.includes('?') ? '&' : '?';
            return `${pathPart}${sep}service_id=${encodeURIComponent(listingId)}${hashPart ? '#' + hashPart : ''}`;
        };

        const renderModalEvents = (events, currentEventId = '') => {
            if (!modalList || !modalEmpty || !modalSubmit) {
                return;
            }
            modalList.textContent = '';
            const hasEvents = Array.isArray(events) && events.length > 0;
            modalList.hidden = !hasEvents;
            modalEmpty.hidden = hasEvents;
            if (modalNoteGroup) {
                modalNoteGroup.hidden = !hasEvents || modalMode === 'change';
            }
            if (modalFooterLink) {
                modalFooterLink.hidden = !hasEvents;
            }
            modalSubmit.hidden = !hasEvents;
            modalSubmit.disabled = true;
            modalSubmit.textContent = modalMode === 'change' ? 'Switch event' : 'Save selection';

            if (!hasEvents) {
                return;
            }

            events.forEach((ev) => {
                const label = document.createElement('label');
                label.className = 'event-radio-card';
                const isBooked = modalMode === 'add' && Boolean(ev.already_added);
                if (isBooked) {
                    label.classList.add('is-disabled');
                }

                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'event_id';
                radio.value = String(ev.event_id);
                radio.disabled = isBooked;
                if (modalMode === 'change' && String(ev.event_id) === String(currentEventId)) {
                    radio.checked = true;
                    modalSubmit.disabled = false;
                }

                const info = document.createElement('div');
                info.className = 'event-radio-info';
                const title = document.createElement('strong');
                title.textContent = ev.event_name;
                const meta = document.createElement('span');
                meta.textContent = `${ev.type_name} · ${ev.date_formatted} · ${ev.event_location}`;
                info.append(title, meta);

                label.append(radio, info);

                if (isBooked) {
                    const badge = document.createElement('span');
                    badge.className = 'status-badge status-confirmed';
                    badge.textContent = 'Already added';
                    label.append(badge);
                }

                modalList.append(label);
            });
        };

        modalList?.addEventListener('change', () => {
            const chosen = modalList.querySelector('input[name="event_id"]:checked');
            if (modalSubmit) {
                modalSubmit.disabled = !chosen;
            }
        });

        const openAddModal = async (trigger, mode) => {
            modalMode = mode;
            activeTrigger = trigger;
            activeListingId = trigger.dataset.listingId || '';
            activeListingName = trigger.dataset.listingName || 'service';
            const currentEventId = trigger.dataset.currentEventId || '';

            setModalError('');
            if (noteTextarea) {
                noteTextarea.value = '';
            }
            if (modalListingInput) {
                modalListingInput.value = activeListingId;
            }
            if (modalTitle) {
                modalTitle.textContent = mode === 'change'
                    ? 'Change event'
                    : `Save ${activeListingName} to an event`;
            }
            const planUrl = buildPlanUrl(activeListingId);
            if (modalPlanBtn) {
                modalPlanBtn.setAttribute('href', planUrl);
            }
            if (modalPlanLink) {
                modalPlanLink.setAttribute('href', planUrl);
            }
            if (modalList) {
                modalList.textContent = 'Loading your events...';
                modalList.hidden = false;
            }
            if (modalEmpty) {
                modalEmpty.hidden = true;
            }
            if (modalSubmit) {
                modalSubmit.disabled = true;
            }

            if (!addModal.open) {
                addModal.showModal();
            }

            try {
                const endpoint = addModal.dataset.eventsEndpoint || 'available-events.php';
                const sep = endpoint.includes('?') ? '&' : '?';
                const url = mode === 'add' && activeListingId
                    ? `${endpoint}${sep}listing_id=${encodeURIComponent(activeListingId)}`
                    : endpoint;
                const resp = await fetch(url, {
                    headers: { Accept: 'application/json' },
                });
                const payload = await resp.json();
                if (!resp.ok || !payload.ok) {
                    setModalError(payload.message || 'Could not load your events.');
                    renderModalEvents([]);
                    return;
                }
                renderModalEvents(payload.events || [], currentEventId);
            } catch (err) {
                setModalError('Could not load your events. Please try again.');
                renderModalEvents([]);
            }
        };

        document.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) {
                return;
            }
            const addTrigger = event.target.closest('[data-open-add-to-event]');
            if (addTrigger instanceof HTMLElement) {
                openAddModal(addTrigger, 'add');
                return;
            }
            const changeTrigger = event.target.closest('[data-open-change-event]');
            if (changeTrigger instanceof HTMLElement) {
                openAddModal(changeTrigger, 'change');
            }
        });

        modalForm?.addEventListener('submit', async (event) => {
            const chosen = modalList?.querySelector('input[name="event_id"]:checked');
            if (!(chosen instanceof HTMLInputElement)) {
                event.preventDefault();
                setModalError('Please choose an event first.');
                return;
            }

            if (modalMode === 'change') {
                event.preventDefault();
                window.location.href = `service.php?id=${encodeURIComponent(activeListingId)}&event_id=${encodeURIComponent(chosen.value)}`;
                return;
            }

            if (!window.fetch) {
                return;
            }

            event.preventDefault();
            setModalError('');
            if (modalSubmit) {
                modalSubmit.disabled = true;
                modalSubmit.textContent = 'Adding...';
            }

            const fd = new FormData(modalForm);
            try {
                const resp = await fetch(modalForm.getAttribute('action') || 'service-selection.php', {
                    method: 'POST',
                    body: fd,
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'fetch',
                    },
                });
                const payload = await resp.json();
                if (!resp.ok || !payload.ok) {
                    setModalError(payload.message || 'Could not add this service to the event.');
                    if (modalSubmit) {
                        modalSubmit.disabled = false;
                        modalSubmit.textContent = 'Save selection';
                    }
                    return;
                }

                addModal.close();
                showServiceFeedback(
                    payload.message || `Added to ${payload.event_name || 'event'}`,
                    'success',
                    payload.view_event_href || ''
                );

                if (activeTrigger) {
                    const badge = document.createElement('span');
                    badge.className = 'status-badge status-pending';
                    badge.setAttribute('aria-label', 'Saved selection');
                    badge.textContent = 'Saved selection';
                    activeTrigger.replaceWith(badge);
                }

                if (payload.tray && serviceTray) {
                    renderServiceTray(payload.tray, {
                        csrfToken: String(fd.get('csrf_token') || ''),
                        eventId: String(fd.get('event_id') || ''),
                        returnPage: String(fd.get('return_page') || 'services.php'),
                        returnQuery: String(fd.get('return_query') || ''),
                    });
                }
            } catch (err) {
                modalForm.submit();
            }
        });
    };
    window.initSaloAddToEventModal = initAddToEventModal;
    initAddToEventModal();

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-service-add-form]')) {
            return;
        }
        const submitBtn = form.querySelector('button[type="submit"]');
        if (!window.fetch || !submitBtn || submitBtn.disabled) {
            return;
        }

        event.preventDefault();
        const origLabel = submitBtn.textContent;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Adding...';

        const fd = new FormData(form);
        try {
            const resp = await fetch(form.getAttribute('action') || 'service-selection.php', {
                method: 'POST',
                body: fd,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'fetch',
                },
            });
            const payload = await resp.json();
            if (!resp.ok || !payload.ok) {
                showServiceFeedback(payload.message || 'Could not add this service.', 'error');
                if (payload.already_added) {
                    const badge = document.createElement('span');
                    badge.className = 'status-badge status-confirmed';
                    badge.setAttribute('aria-label', 'Already added');
                    badge.textContent = 'Already added';
                    form.replaceWith(badge);
                } else {
                    submitBtn.disabled = false;
                    submitBtn.textContent = origLabel;
                }
                return;
            }

            showServiceFeedback(
                payload.message || `Added to ${form.dataset.eventName || 'event'}`,
                'success',
                payload.view_event_href || ''
            );
            const selectedBadge = document.createElement('span');
            selectedBadge.className = 'status-badge status-pending';
            selectedBadge.setAttribute('aria-label', 'Selected for this event');
            selectedBadge.textContent = 'Selected';
            form.replaceWith(selectedBadge);

            renderServiceTray(payload.tray, {
                csrfToken: String(fd.get('csrf_token') || ''),
                eventId: String(fd.get('event_id') || ''),
                returnPage: String(fd.get('return_page') || 'services.php'),
                returnQuery: String(fd.get('return_query') || ''),
            });
        } catch (err) {
            form.submit();
        }
    });

    const titleEditor = document.querySelector('[data-event-title-editor]');
    if (titleEditor) {
        const display = titleEditor.querySelector('[data-event-title-display]');
        const editBtn = titleEditor.querySelector('[data-event-title-edit-btn]');
        const input = titleEditor.querySelector('[data-event-title-input]');
        const hiddenInput = document.querySelector('[data-event-title-hidden]');

        if (display && editBtn && input instanceof HTMLInputElement && hiddenInput instanceof HTMLInputElement) {
            const openTitleEdit = () => {
                input.value = hiddenInput.value || display.textContent || '';
                display.hidden = true;
                editBtn.hidden = true;
                input.hidden = false;
                input.focus();
                input.setSelectionRange(input.value.length, input.value.length);
            };

            const closeTitleEdit = (revert = false) => {
                if (revert) {
                    input.value = display.textContent || hiddenInput.value || '';
                } else {
                    const trimmed = input.value.trim();
                    if (trimmed) {
                        display.textContent = trimmed;
                        hiddenInput.value = trimmed;
                        input.value = trimmed;
                    } else {
                        input.value = display.textContent || hiddenInput.value || '';
                    }
                }
                input.hidden = true;
                display.hidden = false;
                editBtn.hidden = false;
            };

            display.addEventListener('click', openTitleEdit);
            editBtn.addEventListener('click', openTitleEdit);

            input.addEventListener('input', () => {
                const trimmed = input.value.trim();
                if (trimmed) {
                    hiddenInput.value = trimmed;
                    hiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });

            input.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    closeTitleEdit(false);
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    closeTitleEdit(true);
                }
            });

            input.addEventListener('blur', () => {
                closeTitleEdit(false);
            });
        }
    }

    // Header profile/account menu (keyboard & screen-reader accessible across SSR and dynamic headers)
    const closeAllAccountMenus = (restoreFocus = false) => {
        document.querySelectorAll('[data-account-menu]').forEach((wrap) => {
            const toggle = wrap.querySelector('[data-account-menu-toggle]');
            const dropdown = wrap.querySelector('[data-account-menu-dropdown]');
            const wasOpen = dropdown && !dropdown.hidden;
            if (dropdown) dropdown.hidden = true;
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
            if (restoreFocus && wasOpen && toggle instanceof HTMLElement) {
                toggle.focus();
            }
        });
    };

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const toggle = event.target.closest('[data-account-menu-toggle]');
        if (toggle) {
            const wrap = toggle.closest('[data-account-menu]');
            const dropdown = wrap?.querySelector('[data-account-menu-dropdown]');
            if (!dropdown) return;
            const willOpen = dropdown.hidden;
            closeAllAccountMenus(false);
            dropdown.hidden = !willOpen;
            toggle.setAttribute('aria-expanded', String(willOpen));
            if (willOpen) {
                const firstItem = dropdown.querySelector('[role="menuitem"]');
                if (firstItem instanceof HTMLElement) firstItem.focus();
            }
            return;
        }
        if (!event.target.closest('[data-account-menu]')) {
            closeAllAccountMenus(false);
        }
    });

    // Header notification dropdown menu (all signed-in roles)
    const closeAllNotifMenus = (restoreFocus = false) => {
        document.querySelectorAll('[data-notif-menu]').forEach((wrap) => {
            const toggle = wrap.querySelector('[data-notif-menu-toggle]');
            const dropdown = wrap.querySelector('[data-notif-menu-dropdown]');
            const wasOpen = dropdown && !dropdown.hidden;
            if (dropdown) dropdown.hidden = true;
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
            if (restoreFocus && wasOpen && toggle instanceof HTMLElement) {
                toggle.focus();
            }
        });
    };

    const updateNotifBadges = (wrap, unreadCount) => {
        const badge = wrap.querySelector('[data-notif-badge]');
        const toggle = wrap.querySelector('[data-notif-menu-toggle]');
        const markAllBtn = wrap.querySelector('[data-notif-mark-all]');
        const count = Number(unreadCount) || 0;
        if (badge) {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.hidden = count <= 0;
        }
        if (toggle) {
            toggle.setAttribute('aria-label', count > 0 ? `Notifications (${count} unread)` : 'Notifications');
        }
        if (markAllBtn) {
            markAllBtn.hidden = count <= 0;
        }
    };

    const postNotifAction = async (wrap, params, keepalive = false) => {
        const csrf = wrap.getAttribute('data-csrf') || '';
        const body = new URLSearchParams({ csrf_token: csrf, ...params });
        const res = await fetch('/api/notifications.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
            body: body.toString(),
            keepalive,
        });
        if (!res.ok) {
            return null;
        }
        return res.json();
    };

    const renderNotifList = (wrap, data) => {
        const list = wrap.querySelector('[data-notif-list]');
        if (!list) return;
        updateNotifBadges(wrap, data.unread_count ?? 0);
        const items = Array.isArray(data.notifications) ? data.notifications : [];
        list.innerHTML = '';
        if (items.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'notif-menu-empty';
            empty.textContent = 'No notifications yet.';
            list.appendChild(empty);
            return;
        }

        items.forEach((item) => {
            const row = document.createElement('div');
            row.className = `notif-menu-item${item.is_read ? '' : ' is-unread'}`;

            const dot = document.createElement('span');
            dot.className = 'notif-dot';
            dot.setAttribute('aria-hidden', 'true');

            const body = document.createElement('div');
            body.className = 'notif-menu-body';

            const titleEl = document.createElement('div');
            titleEl.className = 'notif-menu-title';
            titleEl.textContent = item.title || 'Notification';

            const msgEl = document.createElement('div');
            msgEl.className = 'notif-menu-message';
            msgEl.textContent = item.message || '';

            if (item.link_url) {
                const link = document.createElement('a');
                link.className = 'notif-menu-link';
                link.href = item.link_url;
                link.append(titleEl, msgEl);
                link.addEventListener('click', () => {
                    if (!item.is_read) {
                        postNotifAction(wrap, {
                            action: 'mark_read',
                            notification_id: String(item.notification_id),
                        }, true).catch(() => {});
                    }
                });
                body.appendChild(link);
            } else {
                body.append(titleEl, msgEl);
            }

            const meta = document.createElement('div');
            meta.className = 'notif-menu-meta';

            const timeEl = document.createElement('span');
            timeEl.className = 'notif-menu-time';
            timeEl.textContent = item.created_at_formatted || '';
            meta.appendChild(timeEl);

            if (!item.is_read) {
                const readBtn = document.createElement('button');
                readBtn.type = 'button';
                readBtn.className = 'notif-item-read-btn';
                readBtn.textContent = 'Mark read';
                readBtn.addEventListener('click', async (e) => {
                    e.stopPropagation();
                    readBtn.disabled = true;
                    try {
                        const updated = await postNotifAction(wrap, {
                            action: 'mark_read',
                            notification_id: String(item.notification_id),
                        });
                        if (updated && updated.ok) {
                            renderNotifList(wrap, updated);
                        }
                    } catch {
                        readBtn.disabled = false;
                    }
                });
                meta.appendChild(readBtn);
            }

            body.appendChild(meta);
            row.append(dot, body);
            list.appendChild(row);
        });
    };

    const loadNotifList = async (wrap) => {
        const list = wrap.querySelector('[data-notif-list]');
        if (list && !list.querySelector('.notif-menu-item')) {
            list.innerHTML = '<p class="notif-menu-empty">Loading notifications...</p>';
        }
        try {
            const res = await fetch('/api/notifications.php', { credentials: 'same-origin' });
            const data = await res.json();
            if (data && data.ok) {
                renderNotifList(wrap, data);
            } else if (list) {
                list.innerHTML = '<p class="notif-menu-empty">Could not load notifications.</p>';
            }
        } catch {
            if (list) {
                list.innerHTML = '<p class="notif-menu-empty">Could not load notifications.</p>';
            }
        }
    };

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const notifToggle = event.target.closest('[data-notif-menu-toggle]');
        if (notifToggle) {
            const wrap = notifToggle.closest('[data-notif-menu]');
            const dropdown = wrap?.querySelector('[data-notif-menu-dropdown]');
            if (!wrap || !dropdown) return;
            const willOpen = dropdown.hidden;
            closeAllAccountMenus(false);
            closeAllNotifMenus(false);
            dropdown.hidden = !willOpen;
            notifToggle.setAttribute('aria-expanded', String(willOpen));
            if (willOpen) {
                loadNotifList(wrap);
            }
            return;
        }
        const markAllBtn = event.target.closest('[data-notif-mark-all]');
        if (markAllBtn) {
            const wrap = markAllBtn.closest('[data-notif-menu]');
            if (!wrap) return;
            markAllBtn.disabled = true;
            postNotifAction(wrap, { action: 'mark_all_read' })
                .then((updated) => {
                    if (updated && updated.ok) {
                        renderNotifList(wrap, updated);
                    }
                })
                .finally(() => {
                    markAllBtn.disabled = false;
                });
            return;
        }
        if (!event.target.closest('[data-notif-menu]')) {
            closeAllNotifMenus(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            const openNotif = document.querySelector('[data-notif-menu-dropdown]:not([hidden])');
            if (openNotif) {
                event.preventDefault();
                closeAllNotifMenus(true);
            }
        }
    });

    document.addEventListener('keydown', (event) => {
        const openDropdown = document.querySelector('[data-account-menu-dropdown]:not([hidden])');
        if (!openDropdown) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeAllAccountMenus(true);
            return;
        }
        if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
            const items = [...openDropdown.querySelectorAll('[role="menuitem"]')].filter((el) => el instanceof HTMLElement);
            if (!items.length) return;
            const idx = items.indexOf(document.activeElement);
            event.preventDefault();
            if (event.key === 'Home') items[0].focus();
            else if (event.key === 'End') items[items.length - 1].focus();
            else if (event.key === 'ArrowDown') items[(idx + 1) % items.length].focus();
            else items[(idx - 1 + items.length) % items.length].focus();
        }
    });

    // Shared "Request this service -> Choose an event" modal controller
    const initRequestServiceModal = () => {
        const reqModal = document.querySelector('[data-request-service-modal]');
        if (!(reqModal instanceof HTMLDialogElement) || reqModal.dataset.initialized === '1') {
            return;
        }
        reqModal.dataset.initialized = '1';
        if (reqModal.parentElement !== document.body) {
            document.body.append(reqModal);
        }

        const titleEl = reqModal.querySelector('[data-request-modal-title]');
        const subtitleEl = reqModal.querySelector('[data-request-modal-subtitle]');
        const errorEl = reqModal.querySelector('[data-request-modal-error]');
        const formEl = reqModal.querySelector('[data-request-modal-form]');
        const listingInput = reqModal.querySelector('[data-request-modal-listing-id]');
        const listEl = reqModal.querySelector('[data-request-modal-list]');
        const emptyEl = reqModal.querySelector('[data-request-modal-empty]');
        const saveEl = reqModal.querySelector('[data-request-modal-save]');
        const submitEl = reqModal.querySelector('[data-request-modal-submit]');
        const footerLinkEl = reqModal.querySelector('[data-request-modal-footer-link]');
        const planBtnEl = reqModal.querySelector('[data-request-modal-plan-btn]');
        const planLinkEl = reqModal.querySelector('[data-request-modal-plan-link]');

        const setError = (msg) => {
            if (!errorEl) return;
            errorEl.textContent = msg;
            errorEl.hidden = !msg;
        };

        const buildPlanUrl = (listingId) => {
            const base = reqModal.dataset.planEventUrl || '/customer/events.php#create-event';
            if (!listingId) return base;
            const [pathPart, hashPart] = base.split('#');
            const sep = pathPart.includes('?') ? '&' : '?';
            return `${pathPart}${sep}service_id=${encodeURIComponent(listingId)}${hashPart ? '#' + hashPart : ''}`;
        };

        const renderEvents = (events) => {
            if (!listEl || !emptyEl || !submitEl) return;
            listEl.textContent = '';
            const hasEvents = Array.isArray(events) && events.length > 0;
            listEl.hidden = !hasEvents;
            emptyEl.hidden = hasEvents;
            if (footerLinkEl) footerLinkEl.hidden = !hasEvents;
            if (saveEl) {
                saveEl.hidden = !hasEvents;
                saveEl.disabled = true;
            }
            submitEl.hidden = !hasEvents;
            submitEl.disabled = true;

            if (!hasEvents) return;

            events.forEach((ev) => {
                const label = document.createElement('label');
                label.className = 'event-radio-card';
                const isBooked = Boolean(ev.already_added);
                if (isBooked) label.classList.add('is-disabled');

                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'event_id';
                radio.value = String(ev.event_id);
                radio.disabled = isBooked;

                const info = document.createElement('div');
                info.className = 'event-radio-info';
                const title = document.createElement('strong');
                title.textContent = ev.event_name;
                const meta = document.createElement('span');
                meta.textContent = `${ev.date_formatted} · ${ev.type_name} · ${ev.event_location}`;
                info.append(title, meta);
                label.append(radio, info);

                if (isBooked) {
                    const badge = document.createElement('span');
                    badge.className = 'status-badge status-confirmed';
                    badge.textContent = 'Already requested';
                    label.append(badge);
                }
                listEl.append(label);
            });
        };

        listEl?.addEventListener('change', () => {
            const chosen = listEl.querySelector('input[name="event_id"]:checked');
            if (saveEl) saveEl.disabled = !chosen;
            if (submitEl) submitEl.disabled = !chosen;
        });

        const openModal = async (trigger) => {
            const listingId = trigger.dataset.listingId || '';
            const listingName = trigger.dataset.listingName || 'this service';
            setError('');
            if (listingInput) listingInput.value = listingId;
            if (titleEl) titleEl.textContent = 'Choose an event';
            if (subtitleEl) subtitleEl.textContent = `Select which event to attach ${listingName} to.`;
            const planUrl = buildPlanUrl(listingId);
            if (planBtnEl) planBtnEl.setAttribute('href', planUrl);
            if (planLinkEl) planLinkEl.setAttribute('href', planUrl);
            if (listEl) {
                listEl.textContent = 'Loading your events...';
                listEl.hidden = false;
            }
            if (emptyEl) emptyEl.hidden = true;
            if (saveEl) {
                saveEl.hidden = false;
                saveEl.disabled = true;
                saveEl.textContent = 'Save selection';
            }
            if (submitEl) {
                submitEl.hidden = false;
                submitEl.disabled = true;
            }
            if (!reqModal.open) reqModal.showModal();

            try {
                const endpoint = reqModal.dataset.eventsEndpoint || '/customer/available-events.php';
                const sep = endpoint.includes('?') ? '&' : '?';
                const url = listingId ? `${endpoint}${sep}listing_id=${encodeURIComponent(listingId)}` : endpoint;
                const resp = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const payload = await resp.json();
                if (!resp.ok || !payload.ok) {
                    setError(payload.message || 'Could not load your events.');
                    renderEvents([]);
                    return;
                }
                renderEvents(payload.events || []);
            } catch (err) {
                setError('Could not load your events. Please try again.');
                renderEvents([]);
            }
        };

        document.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) return;
            const trigger = event.target.closest('[data-request-service]');
            if (trigger instanceof HTMLElement) {
                event.preventDefault();
                openModal(trigger);
            }
        });

        saveEl?.addEventListener('click', async () => {
            const chosen = listEl?.querySelector('input[name="event_id"]:checked');
            if (!(chosen instanceof HTMLInputElement)) {
                setError('Please select an event first.');
                return;
            }
            const listingId = listingInput?.value || '';
            const csrfToken = reqModal.dataset.csrf || '';
            const saveUrl = reqModal.dataset.saveUrl || '/customer/service-selection.php';
            const origText = saveEl.textContent;
            saveEl.disabled = true;
            saveEl.textContent = 'Saving...';
            setError('');

            try {
                const body = new URLSearchParams({
                    csrf_token: csrfToken,
                    action: 'add',
                    event_id: chosen.value,
                    listing_id: listingId,
                    return_page: 'services.php',
                });
                const resp = await fetch(saveUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        Accept: 'application/json',
                        'X-Requested-With': 'fetch',
                    },
                    body: body.toString(),
                });
                const payload = await resp.json();
                if (!resp.ok || !payload.ok) {
                    setError(payload.message || 'Could not save this selection.');
                    saveEl.disabled = false;
                    saveEl.textContent = origText;
                    return;
                }
                reqModal.close();
                showServiceFeedback(
                    payload.message || 'Service saved to your event.',
                    'success',
                    payload.view_event_href || ''
                );
            } catch {
                setError('Could not save this selection. Please try again.');
                saveEl.disabled = false;
                saveEl.textContent = origText;
            }
        });

        formEl?.addEventListener('submit', (event) => {
            const chosen = listEl?.querySelector('input[name="event_id"]:checked');
            if (!(chosen instanceof HTMLInputElement)) {
                event.preventDefault();
                setError('Please choose an event first.');
                return;
            }
            const bookUrl = reqModal.dataset.bookUrl || '/customer/book.php';
            const listingId = listingInput?.value || '';
            event.preventDefault();
            window.location.href = `${bookUrl}?listing_id=${encodeURIComponent(listingId)}&event_id=${encodeURIComponent(chosen.value)}`;
        });
    };
    window.initSaloRequestServiceModal = initRequestServiceModal;
    initRequestServiceModal();

    // Unified collapsible sidebar & mobile drawer (Customer, Provider, Admin)
    const initAppSidebar = () => {
        const adminShell = document.querySelector('[data-admin-shell]');
        if (!(adminShell instanceof HTMLElement) || adminShell.dataset.initialized === '1') {
            return;
        }
        adminShell.dataset.initialized = '1';
        const sidebar = adminShell.querySelector('[data-admin-sidebar]');
        const collapseBtn = adminShell.querySelector('[data-admin-sidebar-collapse]');
        const mobileBtn = document.querySelector('[data-admin-sidebar-mobile-toggle]');
        const mobileCloseBtn = adminShell.querySelector('[data-admin-sidebar-close]');
        const backdrop = adminShell.querySelector('[data-admin-sidebar-backdrop]');
        const STORAGE_KEY = 'salo_admin_sidebar_collapsed';

        const applyCollapsed = (collapsed) => {
            adminShell.classList.toggle('is-collapsed', collapsed);
            if (collapseBtn) {
                collapseBtn.setAttribute('aria-expanded', String(!collapsed));
                collapseBtn.setAttribute('aria-label', collapsed ? 'Expand navigation sidebar' : 'Collapse navigation sidebar');
                collapseBtn.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
            }
        };

        try {
            if (window.localStorage.getItem(STORAGE_KEY) === '1') {
                applyCollapsed(true);
            }
        } catch (err) {
            // Ignore storage access errors.
        }

        collapseBtn?.addEventListener('click', () => {
            const nextCollapsed = !adminShell.classList.contains('is-collapsed');
            applyCollapsed(nextCollapsed);
            try {
                window.localStorage.setItem(STORAGE_KEY, nextCollapsed ? '1' : '0');
            } catch (err) {
                // Ignore storage access errors.
            }
        });

        const setMobileSidebarOpen = (isOpen) => {
            adminShell.classList.toggle('is-mobile-open', isOpen);
            if (mobileBtn) {
                mobileBtn.setAttribute('aria-expanded', String(isOpen));
                mobileBtn.setAttribute('aria-label', isOpen ? 'Close navigation menu' : 'Open navigation menu');
            }
            if (backdrop) {
                backdrop.hidden = !isOpen;
            }
            if (!isOpen && mobileBtn instanceof HTMLElement && document.activeElement && sidebar?.contains(document.activeElement)) {
                mobileBtn.focus();
            }
        };

        mobileBtn?.addEventListener('click', () => {
            setMobileSidebarOpen(!adminShell.classList.contains('is-mobile-open'));
        });
        mobileCloseBtn?.addEventListener('click', () => setMobileSidebarOpen(false));
        backdrop?.addEventListener('click', () => setMobileSidebarOpen(false));
        sidebar?.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => {
                if (window.innerWidth <= 960) {
                    setMobileSidebarOpen(false);
                }
            });
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && adminShell.classList.contains('is-mobile-open')) {
                setMobileSidebarOpen(false);
            }
        });
    };
    window.initSaloAppSidebar = initAppSidebar;
    initAppSidebar();

    // Clickable event & service cards: clicking the card navigates straight to its detail page
    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        if (event.target.closest('a, button, input, select, textarea, label, form, dialog')) {
            return;
        }
        const card = event.target.closest('[data-card-href]');
        if (card instanceof HTMLElement && card.dataset.cardHref) {
            window.location.href = card.dataset.cardHref;
        }
    });

    const initializedPickers = new WeakSet();
    const closeAllSaloPickers = (exceptWrap = null) => {
        document.querySelectorAll('.salo-select-wrap.is-open, .salo-date-wrap.is-open').forEach((wrap) => {
            if (wrap === exceptWrap) {
                return;
            }
            wrap.classList.remove('is-open');
            const trigger = wrap.querySelector('.salo-select-input, .salo-date-trigger');
            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            }
            const panel = wrap.querySelector('.salo-select-menu, .salo-date-popover');
            if (panel) {
                panel.hidden = true;
            }
            if (wrap.classList.contains('salo-select-wrap') && typeof wrap._saloSync === 'function') {
                wrap._saloSync();
            }
        });
    };

    const parseIsoDateLocal = (iso) => {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) {
            return null;
        }
        const [y, m, d] = iso.split('-').map(Number);
        const dt = new Date(y, m - 1, d);
        if (dt.getFullYear() !== y || dt.getMonth() !== m - 1 || dt.getDate() !== d) {
            return null;
        }
        return dt;
    };

    const toIsoDateLocal = (dt) => {
        const y = dt.getFullYear();
        const m = String(dt.getMonth() + 1).padStart(2, '0');
        const d = String(dt.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    };

    const formatDisplayDate = (iso) => {
        const dt = parseIsoDateLocal(iso);
        if (!dt) {
            return '';
        }
        return dt.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
        });
    };

    const enhanceSelectPicker = (select) => {
        if (!(select instanceof HTMLSelectElement) || select.multiple || select.dataset.nativeSelect === '1' || initializedPickers.has(select)) {
            return;
        }

        const staleWrap = select.closest('.salo-select-wrap');
        if (staleWrap && staleWrap.parentNode) {
            select.classList.remove('salo-native-control');
            staleWrap.parentNode.insertBefore(select, staleWrap);
            staleWrap.remove();
        }

        const wrap = document.createElement('div');
        wrap.className = 'salo-select-wrap';
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);
        select.classList.add('salo-native-control');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        const control = document.createElement('div');
        control.className = 'salo-select-control';

        const placeholderOpt = [...select.options].find((o) => o.value === '');
        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'salo-select-input';
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.autocomplete = 'off';
        input.placeholder = placeholderOpt ? placeholderOpt.textContent.trim() : 'Select...';
        if (select.disabled) {
            input.disabled = true;
        }

        const toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className = 'salo-select-toggle';
        toggleBtn.tabIndex = -1;
        toggleBtn.setAttribute('aria-label', 'Toggle options');
        if (select.disabled) {
            toggleBtn.disabled = true;
        }

        const chevronSpan = document.createElement('span');
        chevronSpan.className = 'salo-select-chevron';
        chevronSpan.setAttribute('aria-hidden', 'true');
        chevronSpan.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>';
        toggleBtn.appendChild(chevronSpan);

        control.append(input, toggleBtn);

        const menu = document.createElement('div');
        menu.className = 'salo-select-menu';
        menu.hidden = true;

        const optionsList = document.createElement('div');
        optionsList.className = 'salo-select-options';
        optionsList.setAttribute('role', 'listbox');

        const emptyState = document.createElement('div');
        emptyState.className = 'salo-select-empty';
        emptyState.textContent = 'No matching options';
        emptyState.hidden = true;

        menu.append(optionsList, emptyState);
        wrap.append(control, menu);

        let highlightedIndex = -1;

        const syncInputText = () => {
            const selectedOpt = select.options[select.selectedIndex] || select.options[0];
            if (!selectedOpt || selectedOpt.value === '') {
                input.value = '';
            } else {
                input.value = selectedOpt.textContent.trim();
            }
        };
        wrap._saloSync = syncInputText;

        const getVisibleOptionButtons = () => {
            return [...optionsList.querySelectorAll('.salo-select-option')].filter((btn) => !btn.hidden && !btn.disabled);
        };

        const setHighlighted = (index) => {
            const visible = getVisibleOptionButtons();
            visible.forEach((btn, idx) => {
                btn.classList.toggle('is-highlighted', idx === index);
            });
            highlightedIndex = index;
            if (index >= 0 && visible[index]) {
                visible[index].scrollIntoView({ block: 'nearest' });
            }
        };

        const renderOptions = (query = '') => {
            const q = query.trim().toLowerCase();
            optionsList.innerHTML = '';
            let visibleCount = 0;

            [...select.options].forEach((opt) => {
                const label = opt.textContent.trim();
                if (q !== '' && opt.value === '') {
                    return;
                }
                if (q !== '' && !label.toLowerCase().includes(q)) {
                    return;
                }
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'salo-select-option';
                btn.setAttribute('role', 'option');
                btn.dataset.value = opt.value;
                btn.disabled = opt.disabled;
                const isSelected = opt.value === select.value && opt.selected;
                btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
                if (isSelected) {
                    btn.classList.add('is-selected');
                }
                const textSpan = document.createElement('span');
                textSpan.textContent = label;
                btn.appendChild(textSpan);

                if (isSelected) {
                    const check = document.createElement('span');
                    check.setAttribute('aria-hidden', 'true');
                    check.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
                    btn.appendChild(check);
                }

                btn.addEventListener('mousedown', (event) => {
                    event.preventDefault();
                });

                btn.addEventListener('click', () => {
                    select.value = opt.value;
                    syncInputText();
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    closeMenu(false);
                });

                optionsList.appendChild(btn);
                visibleCount++;
            });

            emptyState.hidden = visibleCount > 0;
            if (visibleCount > 0) {
                const visible = getVisibleOptionButtons();
                const selIdx = visible.findIndex((b) => b.classList.contains('is-selected'));
                setHighlighted(q !== '' ? 0 : (selIdx >= 0 ? selIdx : 0));
            } else {
                highlightedIndex = -1;
            }
        };

        const openMenu = (filterQuery = '') => {
            if (select.disabled) {
                return;
            }
            closeAllSaloPickers(wrap);
            wrap.classList.add('is-open');
            menu.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            renderOptions(filterQuery);
        };

        const closeMenu = (restoreFocus = false) => {
            wrap.classList.remove('is-open');
            menu.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            syncInputText();
            if (restoreFocus) {
                input.focus({ preventScroll: true });
            }
        };

        input.addEventListener('focus', () => {
            openMenu('');
            if (input.value !== '') {
                input.select();
            }
        });

        input.addEventListener('click', () => {
            if (!wrap.classList.contains('is-open')) {
                openMenu('');
                if (input.value !== '') {
                    input.select();
                }
            }
        });

        toggleBtn.addEventListener('mousedown', (event) => {
            event.preventDefault();
        });

        toggleBtn.addEventListener('click', () => {
            if (wrap.classList.contains('is-open')) {
                closeMenu(false);
            } else {
                input.focus({ preventScroll: true });
                openMenu('');
            }
        });

        input.addEventListener('input', () => {
            if (!wrap.classList.contains('is-open')) {
                openMenu(input.value);
            } else {
                renderOptions(input.value);
            }
        });

        input.addEventListener('keydown', (event) => {
            const visible = getVisibleOptionButtons();
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                if (!wrap.classList.contains('is-open')) {
                    openMenu('');
                } else if (visible.length > 0) {
                    setHighlighted((highlightedIndex + 1) % visible.length);
                }
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (!wrap.classList.contains('is-open')) {
                    openMenu('');
                } else if (visible.length > 0) {
                    setHighlighted((highlightedIndex - 1 + visible.length) % visible.length);
                }
            } else if (event.key === 'Enter') {
                if (wrap.classList.contains('is-open') && highlightedIndex >= 0 && visible[highlightedIndex]) {
                    event.preventDefault();
                    visible[highlightedIndex].click();
                }
            } else if (event.key === 'Escape') {
                if (wrap.classList.contains('is-open')) {
                    event.preventDefault();
                    closeMenu(true);
                }
            } else if (event.key === 'Tab') {
                if (wrap.classList.contains('is-open')) {
                    const typed = input.value.trim().toLowerCase();
                    if (typed !== '') {
                        const exact = [...select.options].find((o) => o.value !== '' && o.textContent.trim().toLowerCase() === typed);
                        if (exact) {
                            select.value = exact.value;
                            select.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    } else if (placeholderOpt) {
                        select.value = '';
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    closeMenu(false);
                }
            }
        });

        select.addEventListener('change', syncInputText);
        select.addEventListener('focus', () => input.focus({ preventScroll: true }));
        select.form?.addEventListener('reset', () => {
            requestAnimationFrame(syncInputText);
        });

        syncInputText();
        initializedPickers.add(select);
    };

    const enhanceDatePicker = (input) => {
        if (!(input instanceof HTMLInputElement) || input.type !== 'date' || input.dataset.nativeDate === '1' || initializedPickers.has(input)) {
            return;
        }

        const staleWrap = input.closest('.salo-date-wrap');
        if (staleWrap && staleWrap.parentNode) {
            input.classList.remove('salo-native-control');
            staleWrap.parentNode.insertBefore(input, staleWrap);
            staleWrap.remove();
        }

        const wrap = document.createElement('div');
        wrap.className = 'salo-date-wrap';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        input.classList.add('salo-native-control');
        input.tabIndex = -1;
        input.setAttribute('aria-hidden', 'true');

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'salo-date-trigger';
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-expanded', 'false');
        if (input.disabled) {
            trigger.disabled = true;
        }

        const valueSpan = document.createElement('span');
        valueSpan.className = 'salo-date-value';

        const iconSpan = document.createElement('span');
        iconSpan.className = 'salo-date-icon';
        iconSpan.setAttribute('aria-hidden', 'true');
        iconSpan.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg>';

        trigger.append(valueSpan, iconSpan);

        const popover = document.createElement('div');
        popover.className = 'salo-date-popover';
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-label', 'Choose date');
        popover.hidden = true;

        const header = document.createElement('div');
        header.className = 'salo-date-header';

        const monthLabel = document.createElement('span');
        monthLabel.className = 'salo-date-month-label';

        const navGroup = document.createElement('div');
        navGroup.className = 'salo-date-nav-group';

        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'salo-date-nav';
        prevBtn.setAttribute('aria-label', 'Previous month');
        prevBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>';

        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'salo-date-nav';
        nextBtn.setAttribute('aria-label', 'Next month');
        nextBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>';

        navGroup.append(prevBtn, nextBtn);
        header.append(monthLabel, navGroup);

        const weekdays = document.createElement('div');
        weekdays.className = 'salo-date-weekdays';
        ['S', 'M', 'T', 'W', 'T', 'F', 'S'].forEach((d) => {
            const sp = document.createElement('span');
            sp.textContent = d;
            weekdays.appendChild(sp);
        });

        const grid = document.createElement('div');
        grid.className = 'salo-date-grid';

        const footer = document.createElement('div');
        footer.className = 'salo-date-footer';

        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'salo-date-action';
        clearBtn.textContent = 'Clear';

        const todayBtn = document.createElement('button');
        todayBtn.type = 'button';
        todayBtn.className = 'salo-date-action';
        todayBtn.textContent = 'Today';

        footer.append(clearBtn, todayBtn);
        popover.append(header, weekdays, grid, footer);
        wrap.append(trigger, popover);

        let viewYear = new Date().getFullYear();
        let viewMonth = new Date().getMonth();

        const syncTriggerText = () => {
            const formatted = formatDisplayDate(input.value);
            valueSpan.textContent = formatted || 'mm/dd/yyyy';
            valueSpan.classList.toggle('is-placeholder', !formatted);
        };

        const renderCalendar = () => {
            const minIso = input.min || '';
            const maxIso = input.max || '';
            const selectedIso = input.value || '';
            const todayIso = toIsoDateLocal(new Date());

            const monthDate = new Date(viewYear, viewMonth, 1);
            monthLabel.textContent = monthDate.toLocaleDateString('en-US', {
                month: 'long',
                year: 'numeric',
            });

            const prevMonthLastIso = toIsoDateLocal(new Date(viewYear, viewMonth, 0));
            const nextMonthFirstIso = toIsoDateLocal(new Date(viewYear, viewMonth + 1, 1));
            prevBtn.disabled = Boolean(minIso && prevMonthLastIso < minIso);
            nextBtn.disabled = Boolean(maxIso && nextMonthFirstIso > maxIso);
            todayBtn.disabled = Boolean((minIso && todayIso < minIso) || (maxIso && todayIso > maxIso));

            grid.innerHTML = '';
            const startDayOfWeek = monthDate.getDay();
            const startCellDate = new Date(viewYear, viewMonth, 1 - startDayOfWeek);

            for (let i = 0; i < 42; i++) {
                const cellDate = new Date(startCellDate.getFullYear(), startCellDate.getMonth(), startCellDate.getDate() + i);
                const cellIso = toIsoDateLocal(cellDate);
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'salo-date-day';
                btn.textContent = String(cellDate.getDate());
                btn.setAttribute('aria-label', cellDate.toLocaleDateString('en-US', {
                    month: 'long',
                    day: 'numeric',
                    year: 'numeric',
                }));

                if (cellDate.getMonth() !== viewMonth) {
                    btn.classList.add('is-outside');
                }
                if (cellIso === todayIso) {
                    btn.classList.add('is-today');
                }
                if (cellIso === selectedIso) {
                    btn.classList.add('is-selected');
                    btn.setAttribute('aria-pressed', 'true');
                }
                const isDisabled = Boolean((minIso && cellIso < minIso) || (maxIso && cellIso > maxIso));
                btn.disabled = isDisabled;

                btn.addEventListener('click', () => {
                    input.value = cellIso;
                    syncTriggerText();
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                    closePopover(true);
                });

                grid.appendChild(btn);
            }
        };

        const openPopover = () => {
            if (input.disabled) {
                return;
            }
            closeAllSaloPickers(wrap);
            const anchorDate = parseIsoDateLocal(input.value) || parseIsoDateLocal(input.min) || new Date();
            viewYear = anchorDate.getFullYear();
            viewMonth = anchorDate.getMonth();
            renderCalendar();
            wrap.classList.add('is-open');
            popover.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
        };

        const closePopover = (restoreFocus = false) => {
            wrap.classList.remove('is-open');
            popover.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                trigger.focus({ preventScroll: true });
            }
        };

        trigger.addEventListener('click', () => {
            if (wrap.classList.contains('is-open')) {
                closePopover(false);
            } else {
                openPopover();
            }
        });

        prevBtn.addEventListener('click', () => {
            viewMonth -= 1;
            if (viewMonth < 0) {
                viewMonth = 11;
                viewYear -= 1;
            }
            renderCalendar();
        });

        nextBtn.addEventListener('click', () => {
            viewMonth += 1;
            if (viewMonth > 11) {
                viewMonth = 0;
                viewYear += 1;
            }
            renderCalendar();
        });

        clearBtn.addEventListener('click', () => {
            input.value = '';
            syncTriggerText();
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            closePopover(true);
        });

        todayBtn.addEventListener('click', () => {
            const todayIso = toIsoDateLocal(new Date());
            input.value = todayIso;
            syncTriggerText();
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            closePopover(true);
        });

        popover.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closePopover(true);
            }
        });

        input.addEventListener('change', syncTriggerText);
        input.addEventListener('focus', () => trigger.focus({ preventScroll: true }));
        input.form?.addEventListener('reset', () => {
            requestAnimationFrame(syncTriggerText);
        });

        syncTriggerText();
        initializedPickers.add(input);
    };

    const initSaloPickers = (root = document) => {
        if (!root || typeof root.querySelectorAll !== 'function') {
            return;
        }
        root.querySelectorAll('.field-group select:not([multiple])').forEach(enhanceSelectPicker);
        root.querySelectorAll('.field-group input[type="date"]').forEach(enhanceDatePicker);
    };

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        if (!event.target.closest('.salo-select-wrap, .salo-date-wrap')) {
            closeAllSaloPickers(null);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            const openWrap = document.querySelector('.salo-select-wrap.is-open, .salo-date-wrap.is-open');
            if (openWrap) {
                const trigger = openWrap.querySelector('.salo-select-input, .salo-date-trigger');
                closeAllSaloPickers(null);
                trigger?.focus({ preventScroll: true });
            }
        }
    });

    window.initSaloPickers = initSaloPickers;
    initSaloPickers(document);

});