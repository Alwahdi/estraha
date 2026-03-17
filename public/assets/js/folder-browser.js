(() => {
    'use strict';

    const rootEl = document.getElementById('folder-browser-root');
    if (!rootEl) {
        return;
    }

    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('search')) {
        return;
    }

    const folderGrid = document.getElementById('folder-grid');
    const fileGrid = document.getElementById('ebsection');
    const foldersSection = document.getElementById('folders-section');
    const filesSection = document.getElementById('files-section');
    const recentSection = document.getElementById('recent_items');
    const tmdbSection = document.getElementById('tmdb-section');
    const tmdbBackdrop = document.getElementById('tmdb-backdrop');
    const loader = document.getElementById('folder-list-loader');
    const emptyState = document.getElementById('folder-list-empty');
    const folderEmpty = document.getElementById('folder-empty');
    const fileEmpty = document.getElementById('file-empty');
    const sentinel = document.getElementById('folder-list-sentinel');
    const folderTemplate = document.getElementById('folder-card-template');
    const fileTemplate = document.getElementById('file-card-template');

    if (!folderGrid || !fileGrid || !folderTemplate || !fileTemplate) {
        return;
    }

    const state = {
        path: rootEl.dataset.currentPath || '',
        offset: 0,
        limit: 50,
        loading: false,
        hasMore: true,
        sort: 'name',
        order: 'asc',
    };

    // TMDB Observer
    const tmdbObserver = new IntersectionObserver((entries, observer) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                const card = entry.target;
                const name = card.dataset.name;
                if (name) {
                    fetchTmdbPoster(name, card);
                }
                observer.unobserve(card);
            }
        });
    }, { rootMargin: '100px' });

    const fetchTmdbPoster = async (name, card) => {
        try {
            const res = await fetch(`api/tmdb/poster?name=${encodeURIComponent(name)}`, { cache: 'force-cache' });
            const data = await res.json();

            if (data.success && data.poster) {
                const img = card.querySelector('.js-folder-thumb');
                const fallback = card.querySelector('.js-folder-thumb-fallback');

                if (img) {
                    // Preload image
                    const newImg = new Image();
                    newImg.src = data.poster;
                    newImg.onload = () => {
                        img.src = data.poster;
                        img.style.display = 'block';
                        img.classList.remove('opacity-0');
                        if (fallback) fallback.style.display = 'none';

                        // Optimize for poster aspect ratio (portrait) if needed
                        img.style.objectFit = 'cover';
                    };
                }
            }
        } catch (e) {
            // checking silently
        }
    };

    const badgeMap = {
        video: { icon: 'fa-video', label: 'فيديو', badgeClass: 'bg-red-500/80 border-red-400/50', iconClass: 'fas' },
        audio: { icon: 'fa-music', label: 'صوت', badgeClass: 'bg-blue-500/80 border-blue-400/50', iconClass: 'fas' },
        pdf: { icon: 'fa-file-pdf', label: 'PDF', badgeClass: 'bg-red-600/80 border-red-500/50', iconClass: 'fas' },
        apk: { icon: 'fa-android', label: 'APK', badgeClass: 'bg-green-600/80 border-green-500/50', iconClass: 'fa' },
        exe: { icon: 'fa-gear', label: 'EXE', badgeClass: 'bg-blue-600/80 border-blue-500/50', iconClass: 'fas' },
        document: { icon: 'fa-file-alt', label: 'TXT', badgeClass: 'bg-gray-600/80 border-gray-500/50', iconClass: 'fas' },
        url: { icon: 'fa-link', label: 'رابط', badgeClass: 'bg-purple-500/80 border-purple-400/50', iconClass: 'fas' },
        file: { icon: 'fa-file', label: 'ملف', badgeClass: 'bg-gray-600/80 border-gray-500/50', iconClass: 'fas' },
    };

    const escapeHtml = (value) => {
        const div = document.createElement('div');
        div.textContent = value ?? '';
        return div.innerHTML;
    };

    const setBackdrop = (url) => {
        if (!tmdbBackdrop) {
            return;
        }
        if (url) {
            tmdbBackdrop.style.backgroundImage = `url("${url}")`;
            tmdbBackdrop.classList.add('is-active');
        } else {
            tmdbBackdrop.style.backgroundImage = '';
            tmdbBackdrop.classList.remove('is-active');
        }
    };

    const showTmdbLoading = () => {
        if (!tmdbSection) {
            return;
        }
        tmdbSection.style.display = '';
        tmdbSection.innerHTML = `
            <div class="mb-12">
                <div class="relative rounded-2xl overflow-hidden shadow-2xl" style="background: linear-gradient(135deg, rgba(93,92,222,0.2) 0%, rgba(26,26,26,0.85) 50%, rgba(15,15,15,0.95) 100%);">
                    <div class="relative p-6 md:p-8 text-gray-300">
                        <div class="flex items-center gap-3">
                            <div class="w-5 h-5 rounded-full border-2 border-primary border-t-transparent animate-spin"></div>
                            <span>جاري جلب معلومات TMDB...</span>
                        </div>
                    </div>
                </div>
            </div>`;
    };

    const showTmdbEmpty = (message) => {
        if (!tmdbSection) {
            return;
        }
        tmdbSection.style.display = '';
        tmdbSection.innerHTML = `
            <div class="mb-12">
                <div class="relative rounded-2xl overflow-hidden shadow-2xl" style="background: linear-gradient(135deg, rgba(93,92,222,0.2) 0%, rgba(26,26,26,0.85) 50%, rgba(15,15,15,0.95) 100%);">
                    <div class="relative p-6 md:p-8 text-gray-300">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-info-circle text-primary"></i>
                            <span>${escapeHtml(message || 'لا توجد معلومات TMDB للمجلد الحالي.')}</span>
                        </div>
                    </div>
                </div>
            </div>`;
    };

    const renderTmdbCard = (info) => {
        const title = escapeHtml(info.title || '');
        const original = escapeHtml(info.original_title || '');
        const overview = escapeHtml(info.overview || '');
        const poster = info.poster || '';
        const backdrop = info.backdrop || '';
        const rating = typeof info.rating === 'number' ? info.rating.toFixed(1) : '';
        const voteCount = typeof info.vote_count === 'number' ? info.vote_count.toLocaleString() : '';
        const year = info.release_date ? String(info.release_date).slice(0, 4) : '';
        const genres = Array.isArray(info.genres) ? info.genres.slice(0, 3) : [];

        return `
            <div class="mb-12">
                <div class="relative rounded-2xl overflow-hidden shadow-2xl" style="background: linear-gradient(135deg, rgba(93,92,222,0.3) 0%, rgba(26,26,26,0.9) 50%, rgba(15,15,15,0.95) 100%);">
                    ${backdrop ? `<div class="absolute inset-0 opacity-20"><img src="${escapeHtml(backdrop)}" alt="Background" class="w-full h-full object-cover"></div>` : ''}
                    <div class="relative p-6 md:p-8">
                        <div class="flex flex-col md:flex-row gap-6">
                            ${poster ? `<div class="flex-shrink-0"><img src="${escapeHtml(poster)}" alt="${title}" class="w-48 md:w-64 rounded-xl shadow-2xl"></div>` : ''}
                            <div class="flex-1">
                                <h1 class="text-2xl md:text-3xl lg:text-4xl font-bold mb-3 text-white">${title}</h1>
                                ${original && original !== title ? `<p class="text-gray-400 text-sm mb-4">${original}</p>` : ''}
                                <div class="flex flex-wrap items-center gap-4 mb-4">
                                    ${rating ? `
                                        <div class="flex items-center gap-2 bg-yellow-500/20 border border-yellow-500/50 rounded-lg px-3 py-1.5">
                                            <i class="fas fa-star text-yellow-400"></i>
                                            <span class="text-yellow-300 font-semibold">${rating}</span>
                                            ${voteCount ? `<span class="text-yellow-400/70 text-xs">(${voteCount})</span>` : ''}
                                        </div>` : ''}
                                    ${year ? `
                                        <div class="flex items-center gap-2 text-gray-300">
                                            <i class="fas fa-calendar text-gray-400"></i>
                                            <span>${year}</span>
                                        </div>` : ''}
                                    ${genres.length ? `
                                        <div class="flex flex-wrap gap-2">
                                            ${genres.map((g) => `<span class="px-2 py-1 bg-primary/20 border border-primary/50 rounded text-xs text-primary">${escapeHtml(g)}</span>`).join('')}
                                        </div>` : ''}
                                </div>
                                ${overview ? `<p class="text-gray-300 mb-6 leading-relaxed">${overview}</p>` : ''}
                            </div>
                        </div>
                    </div>
                </div>
            </div>`;
    };

    const updateRecentAndTmdb = async () => {
        const isRoot = !state.path;
        if (recentSection) {
            recentSection.style.display = isRoot ? '' : 'none';
        }
        if (!tmdbSection) {
            return;
        }
        if (isRoot) {
            tmdbSection.innerHTML = '';
            tmdbSection.style.display = 'none';
            setBackdrop('');
            return;
        }
        showTmdbLoading();
        try {
            const response = await fetch(`api/tmdb_info.php?path=${encodeURIComponent(state.path)}`, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
                credentials: 'same-origin',
            });
            const data = await response.json();
            if (data && data.found === true) {
                tmdbSection.innerHTML = renderTmdbCard(data);
                setBackdrop(data.backdrop || '');
                return;
            }
            if (data && data.error) {
                showTmdbEmpty(data.message || data.error);
                setBackdrop('');
                return;
            }
            showTmdbEmpty('لا توجد معلومات TMDB للمجلد الحالي.');
            setBackdrop('');
        } catch (error) {
            console.error('TMDB fetch error:', error);
            showTmdbEmpty('تعذر تحميل معلومات TMDB حالياً.');
            setBackdrop('');
        }
    };

    const setLoading = (isLoading) => {
        state.loading = isLoading;
        if (loader) {
            loader.style.display = isLoading ? 'flex' : 'none';
        }
    };

    const clearGrids = () => {
        folderGrid.innerHTML = '';
        fileGrid.innerHTML = '';
        if (emptyState) {
            emptyState.style.display = 'none';
        }
        if (folderEmpty) {
            folderEmpty.style.display = 'none';
        }
        if (fileEmpty) {
            fileEmpty.style.display = 'none';
        }
    };

    const showEmptyState = (show) => {
        if (emptyState) {
            emptyState.style.display = show ? 'block' : 'none';
        }
    };

    const renderFolderCard = (item) => {
        const node = folderTemplate.content.firstElementChild.cloneNode(true);
        node.dataset.dir = item.dir || 'auto';
        node.dataset.name = item.name; // Store name for TMDB
        const link = node.querySelector('.js-folder-link');
        const title = node.querySelector('.js-folder-name');
        const img = node.querySelector('.js-folder-thumb');
        const fallback = node.querySelector('.js-folder-thumb-fallback');
        const favoriteBtn = node.querySelector('.favorite-btn');
        const newBadge = node.querySelector('.js-new-badge');
        const lockBadge = node.querySelector('.js-lock-badge');

        // Poster Placeholder
        // Check if we already have a poster styling class or element to avoid duplication

        if (link) {
            link.href = item.link;
            link.title = `افتح المجلد: ${item.name}`;
        }
        if (title) {
            title.textContent = item.name;
            title.setAttribute('dir', item.dir || 'auto');
            title.setAttribute('title', item.name);
        }
        if (img) {
            const src = item.thumb || item.fallback_thumb || '';
            img.src = src;
            img.alt = item.name || 'Folder';
            img.classList.add('transition-opacity', 'duration-500'); // Smooth fade

            if (!src) {
                img.style.display = 'none';
                if (fallback) {
                    fallback.style.display = 'flex';
                }
            } else {
                img.onerror = () => {
                    if (item.fallback_thumb && img.src !== item.fallback_thumb) {
                        img.src = item.fallback_thumb;
                        return;
                    }
                    img.style.display = 'none';
                    if (fallback) {
                        fallback.style.display = 'flex';
                    }
                };
            }
        }
        if (favoriteBtn) {
            favoriteBtn.setAttribute('data-path', item.enc_path || '');
            favoriteBtn.setAttribute('data-is-folder', 'true');
        }
        if (newBadge) {
            newBadge.style.display = item.is_new ? 'flex' : 'none';
        }
        if (lockBadge) {
            lockBadge.style.display = item.is_locked ? 'block' : 'none';
        }

        // Mark for TMDB observation
        if (tmdbObserver) {
            tmdbObserver.observe(node);
        }

        return node;
    };

    const renderFileCard = (item) => {
        const node = fileTemplate.content.firstElementChild.cloneNode(true);
        const badge = badgeMap[item.file_type] || badgeMap.file;
        const link = node.querySelector('.js-file-link');
        const title = node.querySelector('.js-file-name');
        const img = node.querySelector('.js-file-thumb');
        const fallback = node.querySelector('.js-file-thumb-fallback');
        const favoriteBtn = node.querySelector('.favorite-btn');
        const newBadge = node.querySelector('.js-new-badge');
        const badgeEl = node.querySelector('.js-file-badge');
        const badgeIcon = node.querySelector('.js-file-badge-icon');
        const badgeLabel = node.querySelector('.js-file-badge-label');
        const meta = node.querySelector('.js-file-meta');

        if (badgeEl) {
            badgeEl.className = `p-2 ${badge.badgeClass} backdrop-blur-sm rounded-full shadow-lg border js-file-badge`;
            badgeEl.setAttribute('title', badge.label);
        }
        if (badgeIcon) {
            badgeIcon.className = `${badge.iconClass} ${badge.icon} text-sm js-file-badge-icon`;
        }
        if (badgeLabel) {
            badgeLabel.textContent = badge.label;
        }

        if (link) {
            link.href = item.link || '#';
            if (item.target_blank) {
                link.setAttribute('target', '_blank');
                link.setAttribute('rel', 'noopener');
            }
        }
        if (title) {
            title.textContent = item.name;
            title.setAttribute('dir', item.dir || 'auto');
            title.setAttribute('title', item.name);
        }
        if (meta) {
            const size = item.size_human || '';
            const date = item.date || '';
            meta.textContent = [size, date].filter(Boolean).join(' • ');
        }
        if (img) {
            const src = item.thumb || item.fallback_thumb || '';
            img.src = src;
            img.alt = item.name || 'File';
            if (!src) {
                img.style.display = 'none';
                if (fallback) {
                    fallback.style.display = 'flex';
                }
            } else {
                img.onerror = () => {
                    if (item.fallback_thumb && img.src !== item.fallback_thumb) {
                        img.src = item.fallback_thumb;
                        return;
                    }
                    img.style.display = 'none';
                    if (fallback) {
                        fallback.style.display = 'flex';
                    }
                };
            }
        }
        if (favoriteBtn) {
            favoriteBtn.setAttribute('data-path', item.enc_path || '');
            favoriteBtn.setAttribute('data-is-folder', 'false');
        }
        if (newBadge) {
            newBadge.style.display = item.is_new ? 'flex' : 'none';
        }
        return node;
    };

    const renderChunked = (items, renderer, target) => {
        const chunkSize = 20;
        let index = 0;

        const renderNext = () => {
            const fragment = document.createDocumentFragment();
            const end = Math.min(index + chunkSize, items.length);
            for (let i = index; i < end; i += 1) {
                fragment.appendChild(renderer(items[i]));
            }
            target.appendChild(fragment);
            index = end;
            if (index < items.length) {
                requestAnimationFrame(renderNext);
            }
        };

        requestAnimationFrame(renderNext);
    };

    const appendItems = (items) => {
        const folders = items.filter((item) => item.kind === 'folder');
        const files = items.filter((item) => item.kind === 'file');

        if (folders.length > 0) {
            renderChunked(folders, renderFolderCard, folderGrid);
        }
        if (files.length > 0) {
            renderChunked(files, renderFileCard, fileGrid);
        }
        if (foldersSection) {
            foldersSection.style.display = folders.length > 0 ? '' : 'none';
        }
        if (filesSection) {
            filesSection.style.display = files.length > 0 ? '' : 'none';
        }
        if (folderEmpty) {
            folderEmpty.style.display = folders.length === 0 ? 'block' : 'none';
        }
        if (fileEmpty) {
            fileEmpty.style.display = files.length === 0 ? 'block' : 'none';
        }
    };

    const fetchItems = async (reset = false) => {
        if (state.loading || (!state.hasMore && !reset)) {
            return;
        }
        if (reset) {
            state.offset = 0;
            state.hasMore = true;
            clearGrids();
        }
        setLoading(true);

        const params = new URLSearchParams();
        if (state.path) {
            params.set('path', state.path);
        }
        params.set('offset', String(state.offset));
        params.set('limit', String(state.limit));
        params.set('sort', state.sort);
        params.set('order', state.order);

        try {
            const response = await fetch(`api/folder_list.php?${params.toString()}`, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
                credentials: 'same-origin',
            });
            const data = await response.json();

            if (data && data.ok === false && data.error === 'path_locked') {
                if (data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
            }

            if (!data || data.ok !== true) {
                throw new Error(data?.error || 'invalid_response');
            }
            state.hasMore = Boolean(data.has_more);
            state.offset += data.items.length;
            appendItems(data.items);
            showEmptyState(data.total === 0);
        } catch (error) {
            console.error('Folder list error:', error);
        } finally {
            setLoading(false);
        }
    };

    const navigateToPath = (encPath, href) => {
        state.path = encPath || '';
        state.offset = 0;
        state.hasMore = true;
        window.history.pushState({ path: state.path }, '', href);
        fetchItems(true);
        updateRecentAndTmdb();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    document.addEventListener('click', (event) => {
        const anchor = event.target.closest('a');
        if (!anchor) {
            return;
        }
        if (!anchor.classList.contains('js-folder-link')) {
            return;
        }
        event.preventDefault();
        const href = anchor.getAttribute('href');
        if (!href) {
            return;
        }
        const url = new URL(href, window.location.href);
        const encPath = url.searchParams.get('path') || '';
        navigateToPath(encPath, url.pathname + url.search);
    });

    window.addEventListener('popstate', () => {
        const params = new URLSearchParams(window.location.search);
        state.path = params.get('path') || '';
        fetchItems(true);
        updateRecentAndTmdb();
    });

    if (sentinel) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    fetchItems(false);
                }
            });
        }, { rootMargin: '200px' });
        observer.observe(sentinel);
    }

    fetchItems(true);
    updateRecentAndTmdb();
})();
