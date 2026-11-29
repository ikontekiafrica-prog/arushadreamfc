/******************************************
    File Name: custom.js
/****************************************** */

(function($) {
    "use strict";

    /* ==============================================
    AFFIX
    =============================================== */
    $('.megamenu').affix({
        offset: {
            top: 800,
            bottom: function() {
                return (this.bottom = $('.footer').outerHeight(true))
            }
        }
    })

    /* ==============================================
    BACK TOP
    =============================================== */
    jQuery(window).scroll(function() {
        if (jQuery(this).scrollTop() > 1) {
            jQuery('.dmtop').css({
                bottom: "75px"
            });
        } else {
            jQuery('.dmtop').css({
                bottom: "-100px"
            });
        }
    });

    /* ==============================================
       LOADER (disabled for instant page paint) -->
        =============================================== */
    $("#preloader, .preloader").remove();

    /* ==============================================
     FUN FACTS -->
     =============================================== */

    function count($this) {
        var current = parseInt($this.html(), 10);
        current = current + 50; /* Where 50 is increment */
        $this.html(++current);
        if (current > $this.data('count')) {
            $this.html($this.data('count'));
        } else {
            setTimeout(function() {
                count($this)
            }, 30);
        }
    }
    $(".stat_count, .stat_count_download").each(function() {
        $(this).data('count', parseInt($(this).html(), 10));
        $(this).html('0');
        count($(this));
    });

    /* ==============================================
     TOOLTIP -->
     =============================================== */
    $('[data-toggle="tooltip"]').tooltip()
    $('[data-toggle="popover"]').popover()

    /* ==============================================
     MATCH FIXTURE REAL-TIME COUNTDOWN & LIVE LIFECYCLE -->
     Automatically synced with dynamic calendar via window.adfcSetCountdownTarget()
     Transitions automatically: Upcoming -> LIVE NOW (90 min) -> Full Time refresh
     =============================================== */
    function initMatchCountdown() {
        var el = document.getElementById('countdown-1');
        if (!el) return;

        var kickoffMs = null;
        var fullTimeMs = null;
        var callbacks = null;
        var lastPhase = null;

        function updateTimer() {
            if (!kickoffMs) return;
            var now = Date.now();

            if (fullTimeMs && now >= fullTimeMs) {
                if (lastPhase !== 'fulltime') {
                    lastPhase = 'fulltime';
                    if (callbacks && typeof callbacks.onFullTime === 'function') {
                        callbacks.onFullTime();
                    }
                }
                return;
            }

            if (now >= kickoffMs) {
                var elapsedMin = Math.max(1, Math.min(90, Math.floor((now - kickoffMs) / 60000) + 1));
                if (lastPhase !== 'live') {
                    lastPhase = 'live';
                }
                if (callbacks && typeof callbacks.onLive === 'function') {
                    callbacks.onLive(elapsedMin);
                }
                return;
            }

            if (lastPhase !== 'upcoming') {
                lastPhase = 'upcoming';
                if (callbacks && typeof callbacks.onUpcoming === 'function') {
                    callbacks.onUpcoming();
                }
            }

            var distance = kickoffMs - now;
            var days = Math.floor(distance / (1000 * 60 * 60 * 24));
            var hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            var minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            var seconds = Math.floor((distance % (1000 * 60)) / 1000);

            var daysEl = el.querySelector('.days');
            var hoursEl = el.querySelector('.hours');
            var minsEl = el.querySelector('.minutes');
            var secsEl = el.querySelector('.seconds');

            if (daysEl) daysEl.textContent = (days < 10 ? '0' : '') + days;
            if (hoursEl) hoursEl.textContent = (hours < 10 ? '0' : '') + hours;
            if (minsEl) minsEl.textContent = (minutes < 10 ? '0' : '') + minutes;
            if (secsEl) secsEl.textContent = (seconds < 10 ? '0' : '') + seconds;
        }

        window.adfcSetCountdownTarget = function(kickoffStr, fullTimeStr, opts) {
            if (!kickoffStr) {
                kickoffMs = null;
                fullTimeMs = null;
                callbacks = null;
                lastPhase = null;
                return;
            }
            var parsedStart = new Date(String(kickoffStr).indexOf('T') !== -1 ? kickoffStr : String(kickoffStr).replace(' ', 'T') + '+03:00');
            if (isNaN(parsedStart.getTime())) return;
            kickoffMs = parsedStart.getTime();
            if (fullTimeStr) {
                var parsedEnd = new Date(String(fullTimeStr).indexOf('T') !== -1 ? fullTimeStr : String(fullTimeStr).replace(' ', 'T') + '+03:00');
                fullTimeMs = isNaN(parsedEnd.getTime()) ? (kickoffMs + 90 * 60 * 1000) : parsedEnd.getTime();
            } else {
                fullTimeMs = kickoffMs + 90 * 60 * 1000;
            }
            callbacks = opts || null;
            lastPhase = null;
            updateTimer();
        };

        setInterval(updateTimer, 1000);
    }
    initMatchCountdown();

    /* ==============================================
     UNIFIED FORM HANDLERS (Sponsorship & Support)
     Persists to PHP/MySQL Admin Portal (portal/api/submit.php) with Google
     reCAPTCHA v3 verification and provides instant WhatsApp Direct follow-up.
     =============================================== */
    var ADFC_RECAPTCHA_SITE_KEY = '6LdSpDIuAAAAALtrFB9tCLWfOlTSQYrmHEp3VXKY';

    function postToPortalApi(payload) {
        if (window.location.protocol.indexOf('http') !== 0 || typeof fetch !== 'function') {
            return Promise.resolve({ ok: true });
        }
        return fetch('portal/api/submit.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
        .then(function(res) { return res.json().catch(function() { return { ok: res.ok }; }); })
        .catch(function() {
            return { ok: false, error: 'Unable to reach server right now.' };
        });
    }

    function executeRecaptchaV3(action) {
        return new Promise(function(resolve) {
            if (window.grecaptcha && typeof window.grecaptcha.ready === 'function') {
                window.grecaptcha.ready(function() {
                    window.grecaptcha.execute(ADFC_RECAPTCHA_SITE_KEY, { action: action })
                        .then(function(token) { resolve(token || ''); })
                        .catch(function() { resolve(''); });
                });
            } else {
                resolve('');
            }
        });
    }

    jQuery(document).ready(function($) {
        // Sponsorship & Donation Pledge Form (reCAPTCHA v3 protected)
        $('#supportform').on('submit', function(e) {
            e.preventDefault();
            var $form = $(this);
            var $submitBtn = $form.find('button[type="submit"]');
            var sponsorName = $('#sponsor_name').val();
            var sponsorEmail = $('#sponsor_email').val();
            var sponsorPhone = $('#sponsor_phone').val();
            var sponsorTier = $('#sponsor_tier').val();
            var sponsorMsg = $('#sponsor_message').val();

            $submitBtn.prop('disabled', true);

            executeRecaptchaV3('sponsor_pledge').then(function(token) {
                return postToPortalApi({
                    action: 'sponsor',
                    sponsor_name: sponsorName,
                    email: sponsorEmail,
                    phone: sponsorPhone,
                    tier: sponsorTier,
                    message: sponsorMsg,
                    recaptcha_token: token
                });
            }).then(function(res) {
                $submitBtn.prop('disabled', false);
                if (res && res.ok === false) {
                    $('#support_form_response').html(
                        '<div class="alert alert-danger" style="margin-top:20px; background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; border-radius:6px; padding:16px;">' +
                        '<strong>Verification Failed:</strong> ' + (res.error || 'Please try again.') +
                        '</div>'
                    ).fadeIn();
                    return;
                }

                var text = 'ADFC SPONSORSHIP / DONATION PLEDGE:\n' +
                    '• Sponsor/Partner: ' + sponsorName + ' (' + sponsorPhone + ', ' + sponsorEmail + ')\n' +
                    '• Sponsorship Type: ' + sponsorTier + '\n' +
                    '• Message: ' + sponsorMsg;

                var waUrl = 'https://wa.me/255752553876?text=' + encodeURIComponent(text);

                $('#support_form_response').html(
                    '<div class="alert alert-success" style="margin-top:20px; background:#ffedd5; color:#c2410c; border:1px solid #fdba74; border-radius:6px; padding:20px;">' +
                    '<h4><i class="fa fa-heart"></i> Thank You for Supporting Our Young Talents!</h4>' +
                    '<p>Your partnership pledge as <strong>' + sponsorTier + '</strong> has been received with deep gratitude.</p>' +
                    '<p>Connect directly with Team Manager Eng. Matokeo Owden on WhatsApp to coordinate donation details or equipment handover:</p>' +
                    '<a href="' + waUrl + '" target="_blank" class="btn-whatsapp-direct"><i class="fa fa-whatsapp"></i> Connect via WhatsApp Directly</a>' +
                    '</div>'
                ).fadeIn();

                $form[0].reset();
            });
        });
    });

    /* ==============================================
     CODE WRAPPER -->
     =============================================== */

    $('.code-wrapper').on("mousemove", function(e) {
        var offsets = $(this).offset();
        var fullWidth = $(this).width();
        var mouseX = e.pageX - offsets.left;

        if (mouseX < 0) {
            mouseX = 0;
        } else if (mouseX > fullWidth) {
            mouseX = fullWidth
        }

        $(this).parent().find('.divider-bar').css({
            left: mouseX,
            transition: 'none'
        });
        $(this).find('.design-wrapper').css({
            transform: 'translateX(' + (mouseX) + 'px)',
            transition: 'none'
        });
        $(this).find('.design-image').css({
            transform: 'translateX(' + (-1 * mouseX) + 'px)',
            transition: 'none'
        });
    });
    $('.divider-wrapper').on("mouseleave", function() {
        $(this).parent().find('.divider-bar').css({
            left: '50%',
            transition: 'all .3s'
        });
        $(this).find('.design-wrapper').css({
            transform: 'translateX(50%)',
            transition: 'all .3s'
        });
        $(this).find('.design-image').css({
            transform: 'translateX(-50%)',
            transition: 'all .3s'
        });
    });

})(jQuery);

/** TEXT ANIMATION **/

var TxtType = function(el, toRotate, period) {
                this.toRotate = toRotate;
                this.el = el;
                this.loopNum = 0;
                this.period = parseInt(period, 10) || 2000;
                this.txt = '';
                this.tick();
                this.isDeleting = false;
            };
         
            TxtType.prototype.tick = function() {
                var i = this.loopNum % this.toRotate.length;
                var fullTxt = this.toRotate[i];
         
                if (this.isDeleting) {
                this.txt = fullTxt.substring(0, this.txt.length - 1);
                } else {
                this.txt = fullTxt.substring(0, this.txt.length + 1);
                }
         
                this.el.innerHTML = '<span class="wrap">'+this.txt+'</span>';
         
                var that = this;
                var delta = 200 - Math.random() * 100;
         
                if (this.isDeleting) { delta /= 2; }
         
                if (!this.isDeleting && this.txt === fullTxt) {
                delta = this.period;
                this.isDeleting = true;
                } else if (this.isDeleting && this.txt === '') {
                this.isDeleting = false;
                this.loopNum++;
                delta = 500;
                }
         
                setTimeout(function() {
                that.tick();
                }, delta);
            };
         
            window.onload = function() {
                var elements = document.getElementsByClassName('typewrite');
                for (var i=0; i<elements.length; i++) {
                    var toRotate = elements[i].getAttribute('data-type');
                    var period = elements[i].getAttribute('data-period');
                    if (toRotate) {
                      new TxtType(elements[i], JSON.parse(toRotate), period);
                    }
                }
                // INJECT CSS
                var css = document.createElement("style");
                css.type = "text/css";
                css.innerHTML = ".typewrite > .wrap { border-right: 0.08em solid #fff}";
                document.body.appendChild(css);
            };
			
/** menu **/

(function() {
    function closeAllDropdowns(exceptLi) {
        var openItems = document.querySelectorAll('#site-header-inner .nav.navbar-nav > li.dropdown.open');
        openItems.forEach(function(item) {
            if (exceptLi && item === exceptLi) return;
            item.classList.remove('open');
            delete item.dataset.closedByClick;
            var btn = item.querySelector('.nav-arrow-toggle');
            if (btn) btn.setAttribute('aria-expanded', 'false');
            var menu = item.querySelector('.dropdown-menu');
            if (menu) menu.style.display = '';
        });
    }

    // Delegated click handler for arrow toggle button (works on desktop & mobile, even after async header load)
    document.addEventListener('click', function(e) {
        var arrowBtn = e.target.closest ? e.target.closest('#site-header-inner .nav-arrow-toggle') : null;
        if (arrowBtn) {
            e.preventDefault();
            e.stopPropagation();
            var li = arrowBtn.closest('li.dropdown');
            if (!li) return;
            var willOpen = !li.classList.contains('open');
            closeAllDropdowns(li);
            if (willOpen) {
                li.classList.add('open');
                delete li.dataset.closedByClick;
                arrowBtn.setAttribute('aria-expanded', 'true');
            } else {
                li.classList.remove('open');
                li.dataset.closedByClick = '1';
                arrowBtn.setAttribute('aria-expanded', 'false');
            }
            return;
        }

        // Collapse mobile menu when clicking a sub-link on the same page (#anchor)
        var subLink = e.target.closest ? e.target.closest('#site-header-inner .dropdown-menu a') : null;
        if (subLink) {
            closeAllDropdowns(null);
            var collapseEl = document.querySelector('#site-header-inner .js-navbar-collapse');
            if (collapseEl && collapseEl.classList.contains('in') && window.jQuery) {
                window.jQuery(collapseEl).collapse('hide');
            }
            return;
        }

        // Click outside nav closes all open dropdowns
        if (!e.target.closest || !e.target.closest('#site-header-inner .nav.navbar-nav')) {
            closeAllDropdowns(null);
        }
    });

    // Delegated desktop hover (only > 1000px) so hovering opens cleanly without fighting arrow clicks
    document.addEventListener('mouseover', function(e) {
        if (window.innerWidth <= 1000) return;
        var li = e.target.closest ? e.target.closest('#site-header-inner .nav.navbar-nav > li.dropdown') : null;
        if (!li || (e.relatedTarget && li.contains(e.relatedTarget))) return;
        if (li.dataset.closedByClick === '1') return;
        closeAllDropdowns(li);
        li.classList.add('open');
        var btn = li.querySelector('.nav-arrow-toggle');
        if (btn) btn.setAttribute('aria-expanded', 'true');
    });

    document.addEventListener('mouseout', function(e) {
        if (window.innerWidth <= 1000) return;
        var li = e.target.closest ? e.target.closest('#site-header-inner .nav.navbar-nav > li.dropdown') : null;
        if (!li || (e.relatedTarget && li.contains(e.relatedTarget))) return;
        li.classList.remove('open');
        delete li.dataset.closedByClick;
        var btn = li.querySelector('.nav-arrow-toggle');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    });
})();
		 
/** slider js **/

(function( $ ) {
         
         //Function to animate slider captions 
         function doAnimations( elems ) {
         //Cache the animationend event in a variable
         var animEndEv = 'webkitAnimationEnd animationend';
         
         elems.each(function () {
         var $this = $(this),
         $animationType = $this.data('animation');
         $this.addClass($animationType).one(animEndEv, function () {
         $this.removeClass($animationType);
         });
         });
         }
         
         //Variables on page load 
         var $myCarousel = $('#carousel-example-generic'),
         $firstAnimatingElems = $myCarousel.find('.item:first').find("[data-animation ^= 'animated']");
         
         //Initialize carousel 
         $myCarousel.carousel({
              interval: 10000,
              pause: 'hover',
              wrap: true
          });
          
          //Animate captions in first slide on page load 
          doAnimations($firstAnimatingElems);
         
         
         //Other slides to be animated on carousel slide event 
         $myCarousel.on('slide.bs.carousel', function (e) {
         var $animatingElems = $(e.relatedTarget).find("[data-animation ^= 'animated']");
         doAnimations($animatingElems);
         });  
         
         })(jQuery);
		 

		 

/* ==================================================================
   CLIENT-SIDE LIVE SEARCH ENGINE & MODAL
================================================================== */
var ADFC_SEARCH_INDEX = [
    { title: "Home Page", url: "/", snippet: "Arusha Dream Football Centre official portal empowering talents across Arusha, Kilimanjaro, Manyara, Dodoma, and all over Tanzania." },
    { title: "Profile, Founders, Challenges & Legal Docs", url: "/about", snippet: "Centre profile, Founders Dennis Zacharia Shemtoi & Eng. Matokeo Owden, Technical Director Fikiri Elias Mahiza, Challenges, and Legal Documents." },
    { title: "Challenges Faced by the Centre", url: "/about#challenges", snippet: "No permanent training playgrounds, transport, tournament costs, training equipment, hostels, food, water, training shoes, and staff salaries." },
    { title: "Tools & Equipments Owned vs. Required (Missing)", url: "/equipment", snippet: "90+ footballs, 70+ pairs of shoes, cones, bibs, ladders, hurdles, mannequins, Veo Sports Camera, FORZA mini goals, conditioning dummy, and travelling uniforms." },
    { title: "Travelling Uniforms & Match Kits", url: "/equipment#uniforms", snippet: "Official travelling tracksuits, Tribute match kits, and squad uniforms for Under 5 to 20+Above squads." },
    { title: "Programs & Age Groups", url: "/programs", snippet: "Structured football groups for both boys and girls: Under 5, Under 7, Under 9, Under 11, Under 13, Under 15, Under 17, and 20+Above." },
    { title: "Friendly Matches, Calendar & Opportunities", url: "/matches", snippet: "Friendly matches, Centre Calendar, coaching staff (Zuberi Katwila, Paul Nonga), and player/volunteer opportunities." },
    { title: "Sponsors: Tribute Tanzania Limited & Support Us", url: "/sponsors", snippet: "Sponsored supported so far: Tribute Tanzania Limited (90+ footballs, 70+ pairs shoes, 21 mannequins, 120 bibs, 45+ hurdles) and M-Pesa donations." },
    { title: "Donate via M-Pesa & Tigo Pesa", url: "/sponsors#channels", snippet: "Mobile money donation details: M-Pesa +255 752 553 876 (Eng. Matokeo Owden) & Tigo Pesa +255 655 424 590 (Dennis Zacharia Shemtoi)." },
    { title: "Join Free - Player Registration & Trials", url: "/join", snippet: "Player enrollment portal for boys and girls from Under 5 to 20+Above across Arusha, Kilimanjaro, Manyara, Dodoma, and all over Tanzania." },
    { title: "Safeguarding & Child Protection Policy", url: "/safeguarding", snippet: "Zero tolerance for abuse, safe travel, coach standards, and child welfare protection." },
    { title: "Technical Bench, Coaches, Staff & Volunteers", url: "/team", snippet: "President Dennis Zacharia Shemtoi, CEO Eng. Matokeo Owden, Technical Director Fikiri Elias Mahiza, Coaches Abdul Razack Amir, Musa Hussein Mrisho, and Volunteers." },
    { title: "Latest News & Bulletins", url: "/news", snippet: "Updates on enrolled players, tournament results, friendly matches, and education mentorship." },
    { title: "Photo & Match Gallery", url: "/gallery", snippet: "Stadium photos, training drills, kit distribution, and youth tournament moments." },
    { title: "Visit Tanzania - Mountains, Rivers, Ocean, Parks & Wildlife", url: "/visit-tanzania", snippet: "Explore Tanzania's mountains (Kilimanjaro & Mount Meru), rivers (Mara & Rufiji), Indian Ocean (Zanzibar), and national parks & wildlife (Serengeti, Ngorongoro, Tarangire)." },
    { title: "Contact Us & Location", url: "/contact", snippet: "Plot No. 36/37DD Kware Street, Elerai Ward, Sakina Area, Arusha, Tanzania." }
];

function handleSiteSearch(e) {
    if (e && e.preventDefault) e.preventDefault();
    var input = document.getElementById('site-search-input');
    if (!input) return;
    var query = input.value.trim().toLowerCase();
    if (!query) return;

    var modal = document.getElementById('site-search-modal');
    if (!modal) {
        modal = document.createElement('div');
        modal.id = 'site-search-modal';
        modal.innerHTML = 
            '<div class="search-modal-content">' +
                '<div class="search-modal-header">' +
                    '<h4><i class="fa fa-search"></i> Search Results for "<span id="modal-search-term"></span>"</h4>' +
                    '<button type="button" class="search-modal-close" onclick="closeSiteSearchModal()">&times;</button>' +
                '</div>' +
                '<div class="search-modal-body" id="modal-search-results"></div>' +
            '</div>';
        document.body.appendChild(modal);

        modal.addEventListener('click', function(evt) {
            if (evt.target === modal) closeSiteSearchModal();
        });
        document.addEventListener('keydown', function(evt) {
            if (evt.key === 'Escape') closeSiteSearchModal();
        });
    }

    document.getElementById('modal-search-term').textContent = query;
    var resultsBox = document.getElementById('modal-search-results');
    resultsBox.innerHTML = '';

    var matches = ADFC_SEARCH_INDEX.filter(function(item) {
        return item.title.toLowerCase().indexOf(query) !== -1 || item.snippet.toLowerCase().indexOf(query) !== -1;
    });

    if (matches.length === 0) {
        resultsBox.innerHTML = '<div style="padding: 20px; text-align: center; color: #64748b;">No results found for "<strong>' + query + '</strong>". Try searching for <em>programs, donate, register, team,</em> or <em>contact</em>.</div>';
    } else {
        matches.forEach(function(item) {
            var a = document.createElement('a');
            a.className = 'search-result-item';
            a.href = item.url;
            a.innerHTML = '<div class="search-result-title">' + item.title + '</div><p class="search-result-snippet">' + item.snippet + '</p>';
            resultsBox.appendChild(a);
        });
    }

    modal.classList.add('active');
}

function closeSiteSearchModal() {
    var modal = document.getElementById('site-search-modal');
    if (modal) modal.classList.remove('active');
}
