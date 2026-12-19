/*
 * Progressive enhancement only: every feature here has a no-JS fallback.
 * - Mobile menu (<details>): close on Escape, outside click, or link tap.
 * - Scroll reveal: fade-in for .reveal elements (skipped when reduced motion is preferred).
 * - Home splash: tap / key to skip, removed once it has faded (it also ends by itself, in CSS).
 */
(function () {
    'use strict';

    // ---------- Mobile menu ----------
    document.querySelectorAll('details[data-menu]').forEach(function (menu) {
        var summary = menu.querySelector('summary');

        function close(returnFocus) {
            if (!menu.open) return;
            menu.open = false;
            if (returnFocus && summary) summary.focus();
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') close(true);
        });
        document.addEventListener('click', function (event) {
            if (!menu.contains(event.target)) close(false);
        });
        menu.addEventListener('click', function (event) {
            if (event.target.closest('a')) close(false);
        });
        // Close if the screen grows past the mobile breakpoint while open.
        window.matchMedia('(min-width: 64em)').addEventListener('change', function (mq) {
            if (mq.matches) close(false);
        });
    });

    // ---------- Forms: inline validation + sending state ----------
    // Server-side validation is authoritative; this only gives faster feedback with the same wording.
    function fieldInputs(field) {
        return field.querySelectorAll('input:not([type="hidden"]), select, textarea');
    }

    function fieldError(field) {
        var inputs = fieldInputs(field);
        var first = inputs[0];
        if (!first) return '';

        if (first.type === 'radio') {
            var anyChecked = Array.prototype.some.call(inputs, function (i) { return i.checked; });
            return first.required && !anyChecked ? field.dataset.msgRequired : '';
        }
        if (first.type === 'checkbox' && inputs.length === 1) {
            return first.required && !first.checked ? field.dataset.msgRequired : '';
        }
        if (first.type === 'checkbox') return '';

        var v = first.validity;
        if (v.valueMissing || (first.required && first.value.trim() === '')) return field.dataset.msgRequired;
        if (first.type === 'date' && v.rangeUnderflow) return field.dataset.msgFuture;
        if (!v.valid) return field.dataset.msgInvalid;
        return '';
    }

    function showFieldError(field, message) {
        var box = field.querySelector('.field__error');
        var text = box && box.querySelector('[data-error-text]');
        field.classList.toggle('field--error', !!message);
        if (box && text) {
            text.textContent = message;
            box.hidden = !message;
        }
        fieldInputs(field).forEach(function (input) {
            if (message) input.setAttribute('aria-invalid', 'true');
            else input.removeAttribute('aria-invalid');
            if (!box) return;
            var ids = (input.getAttribute('aria-describedby') || '').split(' ').filter(function (id) { return id && id !== box.id; });
            if (message) ids.push(box.id);
            if (ids.length) input.setAttribute('aria-describedby', ids.join(' '));
            else input.removeAttribute('aria-describedby');
        });
    }

    // Set up one form; also called for the pop-up form each time its HTML is (re)loaded.
    function initForm(form) {
        var fields = form.querySelectorAll('[data-field]');
        var summary = form.querySelector('[data-error-summary]');
        var submit = form.querySelector('[data-submit]');
        var attempted = false;

        form.setAttribute('novalidate', '');

        function validateAll() {
            var problems = [];
            fields.forEach(function (field) {
                var msg = fieldError(field);
                showFieldError(field, msg);
                if (msg) {
                    var target = fieldInputs(field)[0];
                    problems.push({ id: target ? target.id : '', message: msg });
                }
            });
            return problems;
        }

        function renderSummary(problems) {
            if (!summary) return;
            var list = summary.querySelector('ul');
            var title = summary.querySelector('.form__summary-title');
            list.innerHTML = '';
            problems.forEach(function (p) {
                var li = document.createElement('li');
                var a = document.createElement('a');
                a.href = '#' + p.id;
                a.textContent = p.message;
                li.appendChild(a);
                list.appendChild(li);
            });
            title.textContent = problems.length === 1 ? 'Please fix this problem:' : 'Please fix these ' + problems.length + ' problems:';
            summary.hidden = problems.length === 0;
        }

        form.addEventListener('submit', function (event) {
            attempted = true;
            var problems = validateAll();
            if (problems.length) {
                event.preventDefault();
                renderSummary(problems);
                if (summary) summary.focus();
                return;
            }
            if (submit) {
                submit.setAttribute('aria-busy', 'true');
                submit.dataset.label = submit.textContent;
                submit.textContent = 'Sending…';
                // Prevent double submits without disabling (a disabled button isn't sent with the form).
                // Pop-up forms are sent by the contact dialog code instead, which guards itself.
                if (!form.hasAttribute('data-ajax')) form.addEventListener('submit', function (e) { e.preventDefault(); });
            }
        });

        // After the first attempt, re-check each field as the visitor fixes it.
        form.addEventListener('change', function (event) {
            if (!attempted) return;
            var field = event.target.closest('[data-field]');
            if (field) showFieldError(field, fieldError(field));
        });
        form.addEventListener('focusout', function (event) {
            if (!attempted) return;
            var field = event.target.closest('[data-field]');
            if (field) showFieldError(field, fieldError(field));
        });

        // Error summary links: focus the field, not just scroll to it.
        if (summary) {
            summary.addEventListener('click', function (event) {
                var link = event.target.closest('a[href^="#"]');
                if (!link) return;
                var target = document.getElementById(link.getAttribute('href').slice(1));
                if (target) { event.preventDefault(); target.focus(); }
            });
            if (!summary.hidden) summary.focus();
        }
    }
    document.querySelectorAll('form[data-validate]').forEach(initForm);

    // Restore the button if the page is shown again from the back/forward cache.
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        document.querySelectorAll('[data-submit][aria-busy="true"]').forEach(function (b) {
            b.removeAttribute('aria-busy');
            if (b.dataset.label) b.textContent = b.dataset.label;
        });
    });

    // Success panel after redirect: move focus there so screen readers announce it.
    var success = document.querySelector('[data-form-success]');
    if (success) success.focus();

    // ---------- Dialog helper (lightbox + bio pop-ups) ----------
    // Built only when <dialog> is supported; otherwise links open the photo and bios expand in place.
    var canDialog = typeof HTMLDialogElement === 'function';

    function makeDialog(className, label) {
        var d = document.createElement('dialog');
        d.className = 'modal ' + className;
        d.setAttribute('aria-label', label);
        d.innerHTML = '<button type="button" class="modal__close" aria-label="Close">' +
            '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>';
        d.querySelector('.modal__close').addEventListener('click', function () { d.close(); });
        // Click on the backdrop (outside the content box) closes.
        d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
        document.body.appendChild(d);
        return d;
    }
    function lockScroll(dialog) {
        document.documentElement.classList.add('has-modal');
        dialog.addEventListener('close', function () { document.documentElement.classList.remove('has-modal'); }, { once: true });
    }

    // ---------- Gallery lightbox ----------
    var galleries = document.querySelectorAll('[data-gallery]');
    if (canDialog && galleries.length) {
        var lb = makeDialog('lightbox', 'Photo viewer');
        lb.insertAdjacentHTML('beforeend',
            '<figure class="lightbox__figure"><img class="lightbox__img" alt=""><figcaption class="lightbox__caption" aria-live="polite"></figcaption></figure>' +
            '<button type="button" class="lightbox__nav lightbox__nav--prev" aria-label="Previous photo"><svg width="28" height="28" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' +
            '<button type="button" class="lightbox__nav lightbox__nav--next" aria-label="Next photo"><svg width="28" height="28" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg></button>');
        var lbImg = lb.querySelector('.lightbox__img');
        var lbCap = lb.querySelector('.lightbox__caption');
        var items = [], index = 0, title = '', opener = null;

        function show(i) {
            index = (i + items.length) % items.length;
            var a = items[index];
            lbImg.src = a.href;
            lbImg.alt = a.querySelector('img').alt;
            lbImg.width = +a.dataset.w; lbImg.height = +a.dataset.h;
            lbCap.textContent = title + ' · ' + (index + 1) + ' of ' + items.length;
            // Warm the cache for the neighbours so prev/next feel instant.
            [index - 1, index + 1].forEach(function (n) {
                var b = items[(n + items.length) % items.length];
                if (b) { var pre = new Image(); pre.src = b.href; }
            });
        }
        lb.querySelector('.lightbox__nav--prev').addEventListener('click', function () { show(index - 1); });
        lb.querySelector('.lightbox__nav--next').addEventListener('click', function () { show(index + 1); });
        lb.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft') { e.preventDefault(); show(index - 1); }
            if (e.key === 'ArrowRight') { e.preventDefault(); show(index + 1); }
        });
        // Swipe left/right on touch screens.
        var startX = null;
        lb.addEventListener('pointerdown', function (e) { startX = e.clientX; });
        lb.addEventListener('pointerup', function (e) {
            if (startX === null) return;
            var dx = e.clientX - startX; startX = null;
            if (Math.abs(dx) > 50) show(index + (dx < 0 ? 1 : -1));
        });
        lb.addEventListener('close', function () { lbImg.removeAttribute('src'); if (opener) opener.focus(); });

        galleries.forEach(function (g) {
            var links = Array.prototype.slice.call(g.querySelectorAll('a[data-lightbox]'));
            links.forEach(function (a, i) {
                a.addEventListener('click', function (e) {
                    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return; // allow "open in new tab"
                    e.preventDefault();
                    items = links; title = g.dataset.gallery; opener = a;
                    show(i);
                    lb.showModal(); lockScroll(lb);
                    lb.querySelector('.lightbox__nav--next').focus();
                });
            });
        });
    }

    // ---------- Team bios as pop-ups ----------
    var bios = document.querySelectorAll('[data-bio]');
    if (canDialog && bios.length) {
        var bd = makeDialog('bio-modal', 'Biography');
        var bdBody = document.createElement('div');
        bdBody.className = 'bio-modal__body';
        bd.appendChild(bdBody);
        var bioOpener = null;
        bd.addEventListener('close', function () { if (bioOpener) bioOpener.focus(); });

        bios.forEach(function (details) {
            var summary = details.querySelector('summary');
            summary.setAttribute('aria-haspopup', 'dialog');
            summary.addEventListener('click', function (e) {
                e.preventDefault(); // keep <details> closed; show the dialog instead
                var card = details.closest('.team-card');
                var name = card.querySelector('h3').textContent;
                var photo = card.querySelector('img.avatar');
                bdBody.innerHTML = '';
                var head = document.createElement('header');
                head.className = 'bio-modal__head';
                if (photo) {
                    var big = document.createElement('img');
                    big.className = 'bio-modal__photo';
                    big.src = photo.currentSrc || photo.src; big.alt = ''; big.width = 160; big.height = 160;
                    head.appendChild(big);
                }
                var h = document.createElement('h2'); h.id = 'bio-modal-title'; h.textContent = name;
                var wrap = document.createElement('div'); wrap.appendChild(h);
                wrap.appendChild(card.querySelector('.badge').cloneNode(true));
                head.appendChild(wrap);
                bdBody.appendChild(head);
                bdBody.appendChild(details.querySelector('.bio__body').cloneNode(true));
                bd.setAttribute('aria-labelledby', 'bio-modal-title');
                bioOpener = summary;
                bd.showModal(); lockScroll(bd);
                bdBody.scrollTop = 0;
            });
        });
    }

    // ---------- Contact form pop-up ----------
    // Links with [data-contact-open] go to /contact#message without JS; with JS they open the form in a dialog.
    // The form is loaded fresh each time (new anti-spam token) and sent in the background.
    var contactLinks = document.querySelectorAll('[data-contact-open]');
    if (canDialog && window.fetch && window.FormData && contactLinks.length) {
        var cd = makeDialog('contact-modal', 'Send us a message');
        cd.setAttribute('aria-labelledby', 'contact-modal-title');
        cd.removeAttribute('aria-label');
        cd.insertAdjacentHTML('beforeend',
            '<div class="contact-modal__body" tabindex="-1"><h2 id="contact-modal-title">Send us a message</h2>' +
            '<p class="text-muted contact-modal__intro">We’ll reply by email or phone. Looking to enrol or book the band? ' +
            'Use the <a href="/academy#enrol">enrolment</a> or <a href="/music#book">booking</a> form.</p>' +
            '<div class="contact-modal__content" aria-live="polite"></div></div>');
        var cdBody = cd.querySelector('.contact-modal__body');
        var cdContent = cd.querySelector('.contact-modal__content');
        var cdOpener = null;
        var cdLoaded = false;
        cd.addEventListener('close', function () { if (cdOpener) cdOpener.focus(); });

        function cdFallback(message) {
            cdContent.innerHTML = '';
            var box = document.createElement('div');
            box.className = 'alert alert--danger';
            box.setAttribute('role', 'alert');
            var p = document.createElement('p');
            p.textContent = message;
            var a = document.createElement('a');
            a.href = '/contact#message';
            a.textContent = 'Open the contact page';
            box.appendChild(p);
            box.appendChild(a);
            cdContent.appendChild(box);
            cdLoaded = false;
        }

        function cdShow(html) {
            cdContent.innerHTML = html;
            var form = cdContent.querySelector('form[data-ajax]');
            if (form) {
                initForm(form);
                bindAjax(form);
                var problem = form.querySelector('.form__alert, [data-error-summary]:not([hidden])');
                if (problem) { if (!problem.hasAttribute('tabindex')) problem.setAttribute('tabindex', '-1'); problem.focus(); }
            } else {
                var done = cdContent.querySelector('[data-form-success]');
                if (done) {
                    done.focus();
                    cdLoaded = false; // next time, start with a fresh form
                }
            }
        }

        function bindAjax(form) {
            var sending = false;
            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented || sending) { event.preventDefault(); return; }
                event.preventDefault();
                sending = true;
                var url = form.getAttribute('action').split('#')[0];
                fetch(url, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' },
                    credentials: 'same-origin'
                }).then(function (r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                }).then(function (data) {
                    cdShow(data.html);
                    cdBody.scrollTop = 0;
                }).catch(function () {
                    sending = false;
                    var btn = form.querySelector('[data-submit]');
                    if (btn) { btn.removeAttribute('aria-busy'); if (btn.dataset.label) btn.textContent = btn.dataset.label; }
                    var alert = form.querySelector('.form__net-error');
                    if (!alert) {
                        alert = document.createElement('div');
                        alert.className = 'alert alert--danger form__net-error';
                        alert.setAttribute('role', 'alert');
                        alert.setAttribute('tabindex', '-1');
                        form.insertBefore(alert, form.firstChild);
                    }
                    alert.textContent = 'Your message could not be sent. Please check your connection and try again, or call us.';
                    alert.focus();
                });
            });
        }

        function cdLoad() {
            cdContent.innerHTML = '<p class="text-muted contact-modal__loading">Loading the form…</p>';
            fetch('/contact/form', { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
                .then(function (html) {
                    cdLoaded = true;
                    cdShow(html);
                    var first = cdContent.querySelector('input:not([type="hidden"]):not([tabindex="-1"]), select, textarea');
                    if (first && window.matchMedia('(pointer: fine)').matches) first.focus(); // no surprise keyboard on phones
                })
                .catch(function () { cdFallback('The form could not be loaded.'); });
        }

        contactLinks.forEach(function (link) {
            link.setAttribute('aria-haspopup', 'dialog');
            link.addEventListener('click', function (event) {
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return; // new tab etc.
                event.preventDefault();
                cdOpener = link;
                cd.showModal(); lockScroll(cd);
                cdBody.scrollTop = 0;
                if (!cdLoaded) cdLoad();
                else cdBody.focus();
            });
        });
    }

    // ---------- Scroll reveal ----------
    var reveals = document.querySelectorAll('.reveal');
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (!reveals.length) return;
    if (reduceMotion || !('IntersectionObserver' in window)) {
        reveals.forEach(function (el) { el.classList.add('is-visible'); });
        return;
    }

    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { rootMargin: '0px 0px -10% 0px', threshold: 0.1 });

    reveals.forEach(function (el) { observer.observe(el); });
})();

// ---------- Home splash ----------
// Whether it shows, and its timing, are decided in the head (layout.php) and CSS; this only adds skipping and
// takes the overlay out of the page once it has faded.
(function () {
    'use strict';

    var splash = document.querySelector('[data-splash]');
    if (!splash || !document.documentElement.classList.contains('splash-on')) return;

    function remove() {
        if (!splash.parentNode) return;
        splash.parentNode.removeChild(splash);
        document.documentElement.classList.remove('splash-on');
        document.removeEventListener('keydown', skip);
    }

    function skip() {
        if (splash.classList.contains('is-skipped')) return;
        splash.classList.add('is-skipped');
        setTimeout(remove, 350);
    }

    splash.addEventListener('animationend', function (event) {
        if (event.target === splash) remove();   // the overlay's own fade-out, not the line or text inside it
    });
    splash.addEventListener('click', skip);
    document.addEventListener('keydown', skip);
    setTimeout(remove, 3500);                     // in case animation events never fire
})();
