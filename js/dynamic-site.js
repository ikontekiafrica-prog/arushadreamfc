/**
 * Arusha Dream Football Centre - Complete Dynamic Frontend Hydrator
 *
 * Treats the PHP/MySQL Admin Portal (portal/api/public.php) as the live single
 * source of truth for all public pages: additions, edits, publish toggles, AND
 * deletions in the portal immediately reflect on the public website.
 * Falls back to static HTML ONLY if the site is opened offline without PHP.
 */
(function () {
  'use strict';

  if (window.location.protocol.indexOf('http') !== 0 || typeof fetch !== 'function') {
    return;
  }

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatDateShort(sqlDate) {
    if (!sqlDate) return '';
    var d = new Date(String(sqlDate).replace(' ', 'T'));
    if (isNaN(d.getTime())) return String(sqlDate);
    var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    return d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
  }

  function formatDateTime(sqlDate) {
    if (!sqlDate) return '';
    var d = new Date(String(sqlDate).replace(' ', 'T'));
    if (isNaN(d.getTime())) return String(sqlDate);
    var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    var hh = (d.getHours() < 10 ? '0' : '') + d.getHours();
    var mm = (d.getMinutes() < 10 ? '0' : '') + d.getMinutes();
    return d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear() + ' • ' + hh + ':' + mm;
  }

  function emptyStateBox(icon, title, subtitle) {
    return (
      '<div class="col-md-12" style="width:100%;">' +
        '<div style="background:#f8fafc; border:1px dashed #cbd5e1; padding:32px 20px; text-align:center; border-radius:6px; margin-bottom:20px;">' +
          '<i class="fa ' + esc(icon) + '" style="font-size:28px; color:#94a3b8; margin-bottom:8px;"></i>' +
          '<h4 style="margin:6px 0 4px; color:#334155; font-weight:700;">' + esc(title) + '</h4>' +
          '<p style="margin:0; font-size:13.5px; color:#64748b;">' + esc(subtitle) + '</p>' +
        '</div>' +
      '</div>'
    );
  }

  function apiGet(query) {
    return fetch('portal/api/public.php?' + query + '&_t=' + Date.now(), { credentials: 'same-origin' })
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (json) {
        if (!json || !json.ok) throw new Error('API error');
        return json;
      });
  }

  function reinitPrettyPhoto() {
    if (window.jQuery && window.jQuery.fn && window.jQuery.fn.prettyPhoto) {
      window.jQuery("a[data-rel^='prettyPhoto']").prettyPhoto({
        animation_speed: 'fast',
        slideshow: 5000,
        autoplay_slideshow: false,
        social_tools: false,
        show_title: true,
        theme: 'pp_default',
        overlay_gallery: false
      });
    }
  }

  // -------------------------------------------------------------------------
  // 0. GLOBAL SITE SETTINGS (data-setting="key")
  // -------------------------------------------------------------------------
  function hydrateSettings() {
    var nodes = document.querySelectorAll('[data-setting]');
    if (!nodes.length) return;

    apiGet('resource=settings').then(function (res) {
      var s = res.data || {};
      nodes.forEach(function (el) {
        var key = el.getAttribute('data-setting');
        if (key && s[key] !== undefined && s[key] !== '') {
          el.textContent = s[key];
        }
      });
    }).catch(function () {});
  }

  // -------------------------------------------------------------------------
  // 1. HOMEPAGE: Next Match Fixture, Fixtures Sidebar, League Standings, News, Team
  // -------------------------------------------------------------------------
  function hydrateHome() {
    var nextMeta = document.getElementById('next-match-meta');
    var fixturesList = document.getElementById('home-fixtures-list');
    var standingsBody = document.getElementById('adults-standings-body');
    var homeNewsCol = document.getElementById('home-news-column');
    var homeTeamGrid = document.getElementById('home-team-grid');

    if (!nextMeta && !fixturesList && !standingsBody && !homeNewsCol && !homeTeamGrid) return;

    apiGet('resource=home').then(function (res) {
      var data = res.data || {};

      // A. Next Match Fixture Banner + Smart Same-Day Multi-Match Live Counters
      var vsList     = document.getElementById('next-match-vs-list');
      var groupPill  = document.getElementById('next-match-group-pill');
      var emptyLeft  = document.getElementById('next-match-empty-left');
      var countdown  = document.getElementById('countdown-1');
      var liveBadge  = document.getElementById('next-match-live-badge');
      var liveMinEl  = document.getElementById('next-match-live-min');
      var headingEl  = document.getElementById('next-match-heading');
      var emptyRight = document.getElementById('next-match-empty-right');
      var homeCrest  = document.getElementById('next-match-home-crest');
      var homeName   = document.getElementById('next-match-home-name');
      var oppCrest   = document.getElementById('next-match-opp-crest');
      var oppName    = document.getElementById('next-match-opp-name');
      var multiStrip = document.getElementById('matchday-multi-strip');
      var multiGrid  = document.getElementById('matchday-multi-grid');
      var multiTitle = document.getElementById('matchday-multi-title');

      if (window._adfcMultiTicker) {
        clearInterval(window._adfcMultiTicker);
        window._adfcMultiTicker = null;
      }

      var matchdayList = Array.isArray(data.matchday_fixtures) && data.matchday_fixtures.length
        ? data.matchday_fixtures
        : (data.next_match ? [data.next_match] : []);

      function focusHeroMatch(nm) {
        if (!nm) {
          if (headingEl) headingEl.textContent = 'Next Match Fixture';
          if (vsList) vsList.style.display = 'none';
          if (groupPill) groupPill.style.display = 'none';
          if (emptyLeft) emptyLeft.style.display = 'block';
          if (countdown) countdown.style.display = 'none';
          if (liveBadge) liveBadge.style.display = 'none';
          if (emptyRight) emptyRight.style.display = 'block';
          if (nextMeta) nextMeta.textContent = 'No upcoming fixtures scheduled yet.';
          if (typeof window.adfcSetCountdownTarget === 'function') {
            window.adfcSetCountdownTarget(null);
          }
          return;
        }

        if (vsList) vsList.style.display = '';
        if (emptyLeft) emptyLeft.style.display = 'none';
        if (emptyRight) emptyRight.style.display = 'none';
        if (groupPill) {
          var pillSpan = groupPill.querySelector('span');
          if (nm.category && pillSpan) {
            pillSpan.textContent = nm.category;
            groupPill.style.display = 'block';
          } else {
            groupPill.style.display = 'none';
          }
        }

        if (homeCrest && nm.home_crest) homeCrest.src = nm.home_crest;
        if (homeName) homeName.textContent = nm.home_team || 'Arusha Dream FC';
        if (oppCrest && nm.opponent_crest) oppCrest.src = nm.opponent_crest;
        if (oppName) oppName.textContent = nm.opponent || '';
        if (nextMeta) {
          nextMeta.textContent = (nm.venue || 'Arusha') + ' | ' + formatDateTime(nm.match_date);
        }

        var showLiveState = function (elapsedMin) {
          if (headingEl) headingEl.textContent = 'Match In Progress';
          if (countdown) countdown.style.display = 'none';
          if (liveBadge) liveBadge.style.display = 'block';
          if (liveMinEl && elapsedMin) liveMinEl.textContent = '• ' + elapsedMin + "'";
        };
        var showUpcomingState = function () {
          if (headingEl) headingEl.textContent = 'Next Match Fixture';
          if (liveBadge) liveBadge.style.display = 'none';
          if (countdown) countdown.style.display = '';
        };

        if (nm.live_state === 'live') {
          showLiveState(nm.elapsed_min);
        } else {
          showUpcomingState();
        }

        if (typeof window.adfcSetCountdownTarget === 'function') {
          window.adfcSetCountdownTarget(nm.kickoff_iso || nm.match_date, nm.fulltime_iso || null, {
            onUpcoming: showUpcomingState,
            onLive: showLiveState,
            onFullTime: function () {
              hydrateHome();
            }
          });
        }
      }

      // Prefer a currently LIVE match as the hero focus, otherwise the earliest upcoming
      var initialFocus = matchdayList.find(function (x) { return x.live_state === 'live'; }) || matchdayList[0] || null;
      focusHeroMatch(initialFocus);

      // Render multi-match same-day strip whenever 2+ active matches share the same matchday
      if (multiStrip && multiGrid) {
        if (matchdayList.length > 1) {
          multiStrip.style.display = 'block';
          if (multiTitle) {
            multiTitle.textContent = matchdayList.length + ' Matches Scheduled on ' + formatDateShort(matchdayList[0].match_date);
          }

          multiGrid.innerHTML = matchdayList.map(function (m, idx) {
            var isFocused = initialFocus && Number(m.id) === Number(initialFocus.id);
            return (
              '<div class="matchday-mini-card' + (isFocused ? ' is-focused' : '') + '" data-md-idx="' + idx + '">' +
                '<div class="matchday-mini-top">' +
                  '<span class="matchday-mini-group">' + esc(m.category || 'Match Fixture') + '</span>' +
                  '<span class="matchday-mini-counter" data-md-counter="' + idx + '">--:--:--</span>' +
                '</div>' +
                '<div class="matchday-mini-teams">' +
                  '<div class="matchday-mini-team">' +
                    '<img src="' + esc(m.home_crest || 'images/client/logo-official.png') + '" alt="">' +
                    '<span>' + esc(m.home_team || 'Arusha Dream FC') + '</span>' +
                  '</div>' +
                  '<span class="matchday-mini-vs">VS</span>' +
                  '<div class="matchday-mini-team right">' +
                    '<span>' + esc(m.opponent) + '</span>' +
                    '<img src="' + esc(m.opponent_crest || 'images/client/opponent-crest.svg') + '" alt="">' +
                  '</div>' +
                '</div>' +
                '<div class="matchday-mini-meta">' +
                  '<span><i class="fa fa-clock-o"></i> ' + esc(formatDateTime(m.match_date)) + '</span>' +
                  '<span>' + esc(m.venue || 'Arusha') + '</span>' +
                '</div>' +
              '</div>'
            );
          }).join('');

          multiGrid.querySelectorAll('[data-md-idx]').forEach(function (card) {
            card.addEventListener('click', function () {
              var i = parseInt(card.getAttribute('data-md-idx'), 10);
              multiGrid.querySelectorAll('.matchday-mini-card').forEach(function (c) { c.classList.remove('is-focused'); });
              card.classList.add('is-focused');
              focusHeroMatch(matchdayList[i]);
            });
          });

          // Independent live 1-second ticker for EVERY same-day match card
          var tickMultiCounters = function () {
            var now = Date.now();
            var anyExpired = false;
            matchdayList.forEach(function (m, idx) {
              var badge = multiGrid.querySelector('[data-md-counter="' + idx + '"]');
              if (!badge) return;
              var startStr = m.kickoff_iso || (String(m.match_date).replace(' ', 'T') + '+03:00');
              var endStr   = m.fulltime_iso || null;
              var kMs = new Date(startStr).getTime();
              var fMs = endStr ? new Date(endStr).getTime() : (kMs + 90 * 60 * 1000);
              if (isNaN(kMs)) return;

              if (now >= fMs) {
                badge.textContent = 'FULL TIME';
                badge.classList.remove('is-live');
                anyExpired = true;
              } else if (now >= kMs) {
                var min = Math.max(1, Math.min(90, Math.floor((now - kMs) / 60000) + 1));
                badge.textContent = '● LIVE ' + min + "'";
                badge.classList.add('is-live');
              } else {
                var diff = kMs - now;
                var d = Math.floor(diff / 86400000);
                var h = Math.floor((diff % 86400000) / 3600000);
                var mn = Math.floor((diff % 3600000) / 60000);
                var s = Math.floor((diff % 60000) / 1000);
                var p = function (n) { return (n < 10 ? '0' : '') + n; };
                badge.textContent = (d > 0 ? d + 'd ' : '') + p(h) + 'h ' + p(mn) + 'm ' + p(s) + 's';
                badge.classList.remove('is-live');
              }
            });
            if (anyExpired) {
              clearInterval(window._adfcMultiTicker);
              window._adfcMultiTicker = null;
              hydrateHome();
            }
          };
          tickMultiCounters();
          window._adfcMultiTicker = setInterval(tickMultiCounters, 1000);
        } else {
          multiStrip.style.display = 'none';
          multiGrid.innerHTML = '';
        }
      }

      // B. Sidebar Match Fixtures List
      if (fixturesList && Array.isArray(data.fixtures)) {
        if (data.fixtures.length > 0) {
          fixturesList.innerHTML = data.fixtures.slice(0, 6).map(function (m) {
            var liveTag = m.live_state === 'live'
              ? '<div style="margin-top:5px;"><span class="adfc-status-pill is-live"><i class="fa fa-circle" style="font-size:7px; color:#ffcb05;"></i> LIVE NOW</span></div>'
              : '';
            return (
              '<div style="text-align:center; font-size:10px; font-weight:700; text-transform:uppercase; color:#16a34a; letter-spacing:0.4px; margin-top:6px;">' +
                esc(m.category || '') +
              '</div>' +
              '<ul>' +
                '<li>' +
                  '<img src="' + esc(m.home_crest || 'images/client/logo-official.png') + '" alt="' + esc(m.home_team || 'ADFC') + '">' +
                  '<span>' + esc(m.home_team || 'Arusha Dream FC') + '</span>' +
                '</li>' +
                '<li class="vs"><span>vs</span></li>' +
                '<li>' +
                  '<img src="' + esc(m.opponent_crest || 'images/client/opponent-crest.svg') + '" alt="' + esc(m.opponent) + '">' +
                  '<span>' + esc(m.opponent) + '</span>' +
                '</li>' +
              '</ul>' +
              '<div style="text-align:center; font-size:11px; color:#64748b; margin:-4px 0 10px; border-bottom:1px solid #f1f5f9; padding-bottom:8px;">' +
                '<div>' + esc(formatDateTime(m.match_date)) + ' • ' + esc(m.venue || 'Arusha') + '</div>' +
                liveTag +
              '</div>'
            );
          }).join('');
        } else {
          fixturesList.innerHTML = '<p style="text-align:center; padding:18px; color:#64748b; font-size:13px; margin:0;">No scheduled match at the moment.</p>';
        }
      }

      // C. 3 Official Squad Group League Standings Boards
      if (standingsBody && Array.isArray(data.standings_boards)) {
        var boards = data.standings_boards;
        var tabsWrap = document.getElementById('standings-board-tabs');
        var subTitleEl = document.getElementById('standings-board-subtitle');

        var renderStandingsBoard = function (idx) {
          var board = boards[idx] || boards[0];
          if (!board) return;
          if (subTitleEl) subTitleEl.textContent = board.group;
          if (tabsWrap) {
            tabsWrap.querySelectorAll('.standings-tab-btn').forEach(function (b, bIdx) {
              b.classList.toggle('active', bIdx === idx);
            });
          }
          if (Array.isArray(board.rows) && board.rows.length > 0) {
            standingsBody.innerHTML = board.rows.map(function (row, rIdx) {
              var highlight = Number(row.is_adfc) === 1 ? ' style="background:#f0fdf4; font-weight:700;"' : '';
              return (
                '<tr' + highlight + '>' +
                  '<td>' + (rIdx + 1) + '</td>' +
                  '<td><img src="' + esc(row.crest_url || 'images/client/opponent-crest.svg') + '" alt="">' + esc(row.team_name) + '</td>' +
                  '<td>' + esc(row.played) + '</td>' +
                  '<td>' + esc(row.won) + '</td>' +
                  '<td>' + esc(row.points) + '</td>' +
                '</tr>'
              );
            }).join('');
          } else {
            standingsBody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:18px; color:#64748b;">No standings entered for this group yet.</td></tr>';
          }
        };

        if (tabsWrap) {
          tabsWrap.innerHTML = boards.map(function (b, idx) {
            return '<button type="button" class="standings-tab-btn" data-board-idx="' + idx + '">' + esc(b.short_label) + '</button>';
          }).join('');
          tabsWrap.querySelectorAll('.standings-tab-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
              renderStandingsBoard(parseInt(btn.getAttribute('data-board-idx'), 10));
            });
          });
        }

        // Auto-select first board that has teams (default to index 0)
        var firstNonEmpty = boards.findIndex(function (b) { return Array.isArray(b.rows) && b.rows.length > 0; });
        renderStandingsBoard(firstNonEmpty >= 0 ? firstNonEmpty : 0);
      }

      // D. Homepage Featured News Cards (exact 2+1 .news-post-holder layout)
      if (homeNewsCol && Array.isArray(data.news)) {
        if (data.news.length > 0) {
          var renderWidget = function (a) {
            var href = '/news-detail?slug=' + encodeURIComponent(a.slug || '');
            return (
              '<div class="news-post-widget">' +
                '<img class="img-responsive" src="' + esc(a.image_url || 'images/client/stadium-coaches-lineup.jpg') + '" alt="' + esc(a.title) + '" loading="lazy" decoding="async">' +
                '<div class="news-post-detail">' +
                  '<span class="date">' + esc(a.category || 'Centre Update') + ' • ' + esc(formatDateShort(a.published_date)) + '</span>' +
                  '<h2><a href="' + href + '">' + esc(a.title) + '</a></h2>' +
                  '<p>' + esc(a.summary) + '</p>' +
                '</div>' +
              '</div>'
            );
          };
          var firstTwo = data.news.slice(0, 2).map(renderWidget).join('');
          var third = data.news.slice(2, 3).map(renderWidget).join('');
          homeNewsCol.innerHTML =
            '<div class="news-post-holder">' + firstTwo + '</div>' +
            (third ? '<div class="news-post-holder">' + third + '</div>' : '');
        } else {
          homeNewsCol.innerHTML = emptyStateBox('fa-newspaper-o', 'No News Yet', 'Latest updates from Arusha Dream Football Centre will appear here.');
        }
      }

      // E. Homepage Recent Match Results (shown only when published results exist)
      var resultsSec  = document.getElementById('home-results-section');
      var resultsGrid = document.getElementById('home-results-grid');
      if (resultsSec && resultsGrid && Array.isArray(data.results)) {
        if (data.results.length > 0) {
          resultsSec.style.display = 'block';
          resultsGrid.innerHTML = data.results.map(function (m) {
            return (
              '<div class="col-md-4 col-sm-6" style="margin-bottom:24px; display:flex;">' +
                '<div class="equip-card" style="width:100%; background:#ffffff;">' +
                  '<div class="equip-img-wrap">' +
                    '<span class="equip-status-badge" style="background:#16a34a; color:#ffffff;">FT: ' + esc(m.score) + '</span>' +
                    '<img src="' + esc(m.image_url || 'images/client/match-live-action.jpg') + '" alt="' + esc((m.home_team || 'Arusha Dream FC') + ' vs ' + m.opponent) + '" loading="lazy" decoding="async">' +
                  '</div>' +
                  '<div class="equip-card-body">' +
                    '<div style="display:flex; align-items:center; justify-content:space-between; gap:8px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:8px 10px; margin-bottom:10px;">' +
                      '<div style="display:flex; align-items:center; gap:6px; min-width:0; flex:1;">' +
                        '<img src="' + esc(m.home_crest || 'images/client/logo-official.png') + '" alt="" style="width:26px; height:26px; object-fit:contain; flex-shrink:0;">' +
                        '<span style="font-size:12px; font-weight:700; color:#0f172a; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">' + esc(m.home_team || 'Arusha Dream FC') + '</span>' +
                      '</div>' +
                      '<span style="background:#0f172a; color:#ffcb05; font-size:12px; font-weight:800; padding:3px 9px; border-radius:4px; white-space:nowrap;">' + esc(m.score) + '</span>' +
                      '<div style="display:flex; align-items:center; justify-content:flex-end; gap:6px; min-width:0; flex:1; text-align:right;">' +
                        '<span style="font-size:12px; font-weight:700; color:#0f172a; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">' + esc(m.opponent) + '</span>' +
                        '<img src="' + esc(m.opponent_crest || 'images/client/opponent-crest.svg') + '" alt="" style="width:26px; height:26px; object-fit:contain; flex-shrink:0;">' +
                      '</div>' +
                    '</div>' +
                    '<div class="equip-qty">' + esc(formatDateShort(m.match_date)) + ' • ' + esc(m.venue || 'Arusha') + '</div>' +
                    '<p style="margin-top:4px;">' + esc(m.caption || (m.category || 'Official Match Result')) + '</p>' +
                  '</div>' +
                '</div>' +
              '</div>'
            );
          }).join('');
        } else {
          resultsSec.style.display = 'none';
          resultsGrid.innerHTML = '';
        }
      }

      // F. Homepage Management & Coaching Staff Strip
      if (homeTeamGrid && Array.isArray(data.team) && data.team.length > 0) {
        homeTeamGrid.innerHTML = data.team.map(function (m, idx) {
          var num = (idx + 1 < 10 ? '0' : '') + (idx + 1);
          return (
            '<div class="team-grid-card">' +
              '<div class="team-column style-2">' +
                '<img src="' + esc(m.photo_url || 'images/client/ceo-matokeo-owden.jpg') + '" alt="' + esc(m.full_name) + '" style="object-fit:cover; object-position:center 16%;" loading="lazy" decoding="async">' +
                '<div class="player-name">' +
                  '<div class="desination-2">' + esc(m.role_title) + '</div>' +
                  '<h5>' + esc(m.full_name) + '</h5>' +
                  '<span class="player-number">' + num + '</span>' +
                '</div>' +
                '<div class="overlay">' +
                  '<div class="team-detail-hover position-center-x">' +
                    '<p>' + esc(m.bio || m.role_title) + '</p>' +
                    '<a class="btn blue-btn" href="/team" tabindex="0">View Details</a>' +
                  '</div>' +
                '</div>' +
              '</div>' +
            '</div>'
          );
        }).join('');
      }
    }).catch(function () {});
  }

  // -------------------------------------------------------------------------
  // 2. NEWS PAGE (news.html)
  // -------------------------------------------------------------------------
  function hydrateNewsPage() {
    var grid = document.getElementById('dynamic-news-grid');
    var bulletins = document.getElementById('dynamic-news-bulletins');
    if (!grid && !bulletins) return;

    apiGet('resource=news&limit=24').then(function (res) {
      var list = Array.isArray(res.data) ? res.data : [];

      if (grid) {
        if (list.length > 0) {
          grid.innerHTML = list.map(function (a) {
            var href = '/news-detail?slug=' + encodeURIComponent(a.slug || '');
            return (
              '<div class="col-lg-6 col-sm-6 col-xs-12">' +
                '<div class="news-post-widget">' +
                  '<img class="img-responsive" src="' + esc(a.image_url || 'images/client/stadium-coaches-lineup.jpg') + '" alt="' + esc(a.title) + '" loading="lazy" decoding="async">' +
                  '<div class="news-post-detail">' +
                    '<span class="date">' + esc(formatDateShort(a.published_date)) + ' • ' + esc(a.category || 'News') + '</span>' +
                    '<h2><a href="' + href + '">' + esc(a.title) + '</a></h2>' +
                    '<p>' + esc(a.summary) + '</p>' +
                  '</div>' +
                '</div>' +
              '</div>'
            );
          }).join('');
        } else {
          grid.innerHTML = emptyStateBox('fa-newspaper-o', 'No News Published Yet', 'Articles published in the Admin Portal will appear here automatically.');
        }
      }

      if (bulletins) {
        if (list.length > 0) {
          bulletins.innerHTML = list.slice(0, 8).map(function (a) {
            var href = '/news-detail?slug=' + encodeURIComponent(a.slug || '');
            return '<li><a href="' + href + '">' + esc(a.title) + '</a></li>';
          }).join('');
        } else {
          bulletins.innerHTML = '<li style="color:#64748b; padding:8px 0;">No bulletins published yet.</li>';
        }
      }
    }).catch(function () {});
  }

  // -------------------------------------------------------------------------
  // 3. SINGLE NEWS ARTICLE (news-detail.html?slug=...)
  // -------------------------------------------------------------------------
  function hydrateNewsDetail() {
    var bodyEl = document.getElementById('article-body');
    if (!bodyEl) return;

    var params = new URLSearchParams(window.location.search);
    var slug = params.get('slug');
    var id = params.get('id');
    if (!slug && !id) return;

    var q = slug ? ('resource=news_item&slug=' + encodeURIComponent(slug)) : ('resource=news_item&id=' + encodeURIComponent(id));
    apiGet(q).then(function (res) {
      var a = res.data;
      if (!a) return;

      document.title = a.title + ' - Arusha Dream Football Centre';
      var crumb = document.getElementById('article-breadcrumb-title');
      var cover = document.getElementById('article-cover-img');
      var meta  = document.getElementById('article-meta-date');
      var title = document.getElementById('article-title');

      if (crumb) crumb.textContent = a.title;
      if (cover && a.image_url) { cover.src = a.image_url; cover.alt = a.title; }
      if (meta) meta.textContent = (a.category || 'Centre Update') + ' | ' + formatDateShort(a.published_date);
      if (title) title.textContent = a.title;

      var paragraphs = String(a.content || a.summary || '').split(/\n\s*\n/).filter(Boolean);
      bodyEl.innerHTML = paragraphs.map(function (p) {
        return '<p>' + esc(p).replace(/\n/g, '<br>') + '</p>';
      }).join('');
    }).catch(function () {});
  }

  // -------------------------------------------------------------------------
  // 4. MATCHES & CALENDAR PAGE (matches.html)
  // -------------------------------------------------------------------------
  function hydrateMatchesPage() {
    var tbody = document.getElementById('dynamic-matches-tbody');
    var cards = document.getElementById('dynamic-matches-cards');
    if (!tbody && !cards) return;

    apiGet('resource=matches').then(function (res) {
      var matches = Array.isArray(res.data) ? res.data : [];

      if (tbody) {
        if (matches.length > 0) {
          tbody.innerHTML = matches.map(function (m) {
            var state = m.live_state || m.status;
            var badgeClass = 'is-result';
            var badgeHtml = 'RESULT';
            if (state === 'live') {
              badgeClass = 'is-live';
              badgeHtml = '<i class="fa fa-circle" style="font-size:7px; color:#ffcb05;"></i> LIVE NOW' + (m.elapsed_min ? ' (' + esc(m.elapsed_min) + "')" : '');
            } else if (state === 'upcoming') {
              badgeClass = 'is-upcoming';
              badgeHtml = 'UPCOMING';
            }
            return (
              '<tr>' +
                '<td><strong>' + esc(formatDateTime(m.match_date)) + '</strong></td>' +
                '<td><strong>' + esc(m.home_team || 'Arusha Dream FC') + '</strong> vs <strong>' + esc(m.opponent) + '</strong>' +
                  (m.score ? ' <span style="color:#16a34a; font-weight:700;">(' + esc(m.score) + ')</span>' : '') + '</td>' +
                '<td>' + esc(m.category || 'Friendly') + '</td>' +
                '<td>' + esc(m.venue || 'Arusha') + '</td>' +
                '<td><span class="adfc-status-pill ' + badgeClass + '">' + badgeHtml + '</span></td>' +
              '</tr>'
            );
          }).join('');
        } else {
          tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:#64748b;">No scheduled matches or published results yet.</td></tr>';
        }
      }

      if (cards) {
        // Showcase cards highlight completed matches that have published results, captions, and photos
        var publishedCards = matches.filter(function (m) {
          return (m.live_state || m.status) === 'completed' && m.score;
        });
        if (publishedCards.length > 0) {
          cards.innerHTML = publishedCards.slice(0, 6).map(function (m) {
            return (
              '<div class="col-md-4 col-sm-6" style="margin-bottom:20px; display:flex;">' +
                '<div class="equip-card" style="width:100%;">' +
                  '<div class="equip-img-wrap">' +
                    '<span class="equip-status-badge">Final: ' + esc(m.score) + '</span>' +
                    '<img src="' + esc(m.image_url || 'images/client/match-live-action.jpg') + '" alt="' + esc(m.title) + '">' +
                  '</div>' +
                  '<div class="equip-card-body">' +
                    '<div class="equip-qty">' + esc(formatDateShort(m.match_date)) + ' • ' + esc(m.venue || 'Arusha') + '</div>' +
                    '<h4>' + esc((m.home_team || 'Arusha Dream FC') + ' vs ' + m.opponent) + '</h4>' +
                    '<p>' + esc(m.caption || (m.category || 'Official Result')) + '</p>' +
                  '</div>' +
                '</div>' +
              '</div>'
            );
          }).join('');
        } else {
          cards.innerHTML = emptyStateBox('fa-futbol-o', 'No Match Reports Published Yet', 'Completed match photos, scores, and reports will appear here once published.');
        }
      }
    }).catch(function () {});
  }

  // -------------------------------------------------------------------------
  // 4B. LIVE INTERACTIVE CENTRE CALENDAR (matches.html#calendar)
  //     Combines scheduled match fixtures + admin events (14-day past retention)
  // -------------------------------------------------------------------------
  function hydrateCentreCalendar() {
    var daysEl     = document.getElementById('adfc-cal-days');
    var monthTitle = document.getElementById('adfc-cal-month-title');
    var selDateEl  = document.getElementById('adfc-cal-selected-date');
    var detailsEl  = document.getElementById('adfc-cal-day-details');
    var agendaEl   = document.getElementById('adfc-cal-agenda');
    var prevBtn    = document.getElementById('adfc-cal-prev');
    var nextBtn    = document.getElementById('adfc-cal-next');
    var todayBtn   = document.getElementById('adfc-cal-today');
    if (!daysEl) return;

    var monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    var shortMonths = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    var todayStr = '';
    var items = [];
    var byDate = {};
    var viewYear = new Date().getFullYear();
    var viewMonth = new Date().getMonth(); // 0..11
    var selectedDate = '';

    function pad2(n) { return (n < 10 ? '0' : '') + n; }

    function renderDayDetails(dateStr) {
      selectedDate = dateStr;
      if (selDateEl) selDateEl.textContent = formatDateShort(dateStr) + (dateStr === todayStr ? ' (Today)' : '');
      var list = byDate[dateStr] || [];
      if (!detailsEl) return;

      if (!list.length) {
        detailsEl.innerHTML =
          '<div style="text-align:center; padding:18px 8px; color:#64748b;">' +
            '<i class="fa fa-calendar-o" style="font-size:24px; color:#94a3b8; margin-bottom:6px;"></i>' +
            '<p style="margin:0; font-size:13.5px;">No scheduled matches or events on this date.</p>' +
          '</div>';
        return;
      }

      detailsEl.innerHTML = list.map(function (ev) {
        var badge = ev.source === 'match' ? (ev.live_state === 'live' ? 'LIVE NOW' : 'Match Fixture') : 'Scheduled Event';
        var pillType = ev.source === 'match' ? ev.event_type : 'training';
        var crestRow = '';
        var metaRow  = '';
        if (ev.source === 'match') {
          crestRow =
            '<div style="display:flex; align-items:center; justify-content:space-between; gap:8px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:7px 9px; margin:8px 0;">' +
              '<div style="display:flex; align-items:center; gap:6px; min-width:0; flex:1;">' +
                '<img src="' + esc(ev.home_crest || 'images/client/logo-official.png') + '" alt="" style="width:24px; height:24px; object-fit:contain; flex-shrink:0;">' +
                '<span style="font-size:12px; font-weight:700; color:#0f172a; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">' + esc(ev.home_team) + '</span>' +
              '</div>' +
              '<span style="background:#0f172a; color:#ffcb05; font-size:11px; font-weight:800; padding:2px 7px; border-radius:4px; white-space:nowrap;">' + esc(ev.score || 'VS') + '</span>' +
              '<div style="display:flex; align-items:center; justify-content:flex-end; gap:6px; min-width:0; flex:1; text-align:right;">' +
                '<span style="font-size:12px; font-weight:700; color:#0f172a; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">' + esc(ev.opponent) + '</span>' +
                '<img src="' + esc(ev.opponent_crest || 'images/client/opponent-crest.svg') + '" alt="" style="width:24px; height:24px; object-fit:contain; flex-shrink:0;">' +
              '</div>' +
            '</div>';
          metaRow = '<div style="font-size:12px; color:#475569; margin-bottom:4px;"><i class="fa fa-map-marker" style="color:#16a34a;"></i> ' + esc(ev.location || 'Arusha') + ' &nbsp;•&nbsp; <i class="fa fa-users" style="color:#16a34a;"></i> ' + esc(ev.audience || '') + '</div>';
        }
        return (
          '<div class="adfc-cal-item-box type-' + esc(pillType) + '">' +
            '<div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:4px;">' +
              '<span style="font-size:10.5px; font-weight:700; text-transform:uppercase; color:#16a34a;">' + esc(badge) + '</span>' +
              (ev.start_time ? '<span style="font-size:11.5px; font-weight:600; color:#475569;"><i class="fa fa-clock-o"></i> ' + esc(ev.start_time) + '</span>' : '') +
            '</div>' +
            '<h5 style="margin:0 0 4px; font-size:14.5px; font-weight:700; color:#0f172a;">' + esc(ev.title) + '</h5>' +
            crestRow +
            metaRow +
            (ev.description ? '<p style="margin:6px 0 0; font-size:12.5px; color:#334155; line-height:1.55;">' + esc(ev.description) + '</p>' : '') +
          '</div>'
        );
      }).join('');
    }

    function renderMonth() {
      if (monthTitle) monthTitle.textContent = monthNames[viewMonth] + ' ' + viewYear;
      var firstDay = new Date(viewYear, viewMonth, 1).getDay();
      var totalDays = new Date(viewYear, viewMonth + 1, 0).getDate();
      var html = '';

      for (var b = 0; b < firstDay; b++) {
        html += '<div class="adfc-cal-day empty"></div>';
      }

      for (var d = 1; d <= totalDays; d++) {
        var dateStr = viewYear + '-' + pad2(viewMonth + 1) + '-' + pad2(d);
        var dayItems = byDate[dateStr] || [];
        var cls = 'adfc-cal-day';
        if (dateStr === todayStr) cls += ' is-today';
        if (dateStr === selectedDate) cls += ' is-selected';

        var pills = dayItems.slice(0, 2).map(function (ev) {
          var icon = ev.source === 'match' ? '<i class="fa fa-futbol-o"></i> ' : '';
          var pillType = ev.source === 'match' ? ev.event_type : 'training';
          return '<div class="adfc-cal-pill type-' + esc(pillType) + '" title="' + esc(ev.title) + '">' + icon + esc(ev.title) + '</div>';
        }).join('');
        if (dayItems.length > 2) {
          pills += '<div class="adfc-cal-more">+' + (dayItems.length - 2) + ' more</div>';
        }

        html +=
          '<div class="' + cls + '" data-cal-date="' + dateStr + '">' +
            '<div class="adfc-cal-day-num">' +
              '<span>' + d + '</span>' +
              (dateStr === todayStr ? '<span class="adfc-cal-today-tag">Today</span>' : '') +
            '</div>' +
            pills +
          '</div>';
      }

      daysEl.innerHTML = html;
      daysEl.querySelectorAll('[data-cal-date]').forEach(function (cell) {
        cell.addEventListener('click', function () {
          var picked = cell.getAttribute('data-cal-date');
          renderDayDetails(picked);
          renderMonth();
        });
      });
    }

    function renderAgenda() {
      if (!agendaEl) return;
      if (!items.length) {
        agendaEl.innerHTML = '<p style="color:#64748b; font-size:13px; text-align:center; margin:12px 0;">No scheduled matches or events yet.</p>';
        return;
      }
      agendaEl.innerHTML = items.map(function (ev) {
        var parts = String(ev.date).split('-');
        var mIdx = parseInt(parts[1], 10) - 1;
        var dayNum = parseInt(parts[2], 10);
        return (
          '<div class="adfc-cal-agenda-row" data-jump-date="' + esc(ev.date) + '">' +
            '<div class="adfc-cal-agenda-date">' +
              '<strong>' + pad2(dayNum) + '</strong>' +
              '<span>' + esc(shortMonths[mIdx] || '') + '</span>' +
            '</div>' +
            '<div style="min-width:0; flex:1;">' +
              '<div style="font-size:13px; font-weight:700; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">' +
                esc(ev.title) + (ev.score ? ' (' + esc(ev.score) + ')' : '') +
              '</div>' +
              '<div style="font-size:11.5px; color:#64748b;">' +
                (ev.source === 'match'
                  ? (esc(ev.start_time || '') + (ev.location ? ' • ' + esc(ev.location) : ''))
                  : (ev.description ? esc(ev.description.slice(0, 60)) : 'Centre Event')) +
                (ev.is_past ? ' • <em>Past</em>' : '') +
              '</div>' +
            '</div>' +
          '</div>'
        );
      }).join('');

      agendaEl.querySelectorAll('[data-jump-date]').forEach(function (row) {
        row.addEventListener('click', function () {
          var dt = row.getAttribute('data-jump-date');
          var parts = dt.split('-');
          viewYear = parseInt(parts[0], 10);
          viewMonth = parseInt(parts[1], 10) - 1;
          renderDayDetails(dt);
          renderMonth();
        });
      });
    }

    if (prevBtn) {
      prevBtn.addEventListener('click', function () {
        viewMonth--;
        if (viewMonth < 0) { viewMonth = 11; viewYear--; }
        renderMonth();
      });
    }
    if (nextBtn) {
      nextBtn.addEventListener('click', function () {
        viewMonth++;
        if (viewMonth > 11) { viewMonth = 0; viewYear++; }
        renderMonth();
      });
    }
    if (todayBtn) {
      todayBtn.addEventListener('click', function () {
        var base = todayStr ? todayStr.split('-') : [String(new Date().getFullYear()), pad2(new Date().getMonth() + 1), pad2(new Date().getDate())];
        viewYear = parseInt(base[0], 10);
        viewMonth = parseInt(base[1], 10) - 1;
        renderDayDetails(base.join('-'));
        renderMonth();
      });
    }

    apiGet('resource=calendar').then(function (res) {
      var payload = res.data || {};
      todayStr = payload.today || (new Date().getFullYear() + '-' + pad2(new Date().getMonth() + 1) + '-' + pad2(new Date().getDate()));
      items = Array.isArray(payload.items) ? payload.items : [];
      byDate = {};
      items.forEach(function (ev) {
        if (!byDate[ev.date]) byDate[ev.date] = [];
        byDate[ev.date].push(ev);
      });

      var todayParts = todayStr.split('-');
      viewYear = parseInt(todayParts[0], 10);
      viewMonth = parseInt(todayParts[1], 10) - 1;

      // Auto-select today if it has events, otherwise the earliest upcoming item, otherwise today
      var defaultPick = todayStr;
      if (!byDate[todayStr] && items.length) {
        var upcomingItem = items.find(function (x) { return x.date >= todayStr; });
        defaultPick = upcomingItem ? upcomingItem.date : items[0].date;
      }
      var pickParts = defaultPick.split('-');
      viewYear = parseInt(pickParts[0], 10);
      viewMonth = parseInt(pickParts[1], 10) - 1;

      renderDayDetails(defaultPick);
      renderMonth();
      renderAgenda();
    }).catch(function () {
      var now = new Date();
      todayStr = now.getFullYear() + '-' + pad2(now.getMonth() + 1) + '-' + pad2(now.getDate());
      renderDayDetails(todayStr);
      renderMonth();
      renderAgenda();
    });
  }

  // -------------------------------------------------------------------------
  // 5. PHOTO GALLERY PAGE (gallery.html)
  // -------------------------------------------------------------------------
  function hydrateGalleryPage() {
    var grid = document.getElementById('dynamic-gallery-grid');
    if (!grid) return;

    apiGet('resource=gallery').then(function (res) {
      var items = Array.isArray(res.data) ? res.data : [];

      if (items.length > 0) {
        grid.innerHTML = items.map(function (it) {
          return (
            '<div class="col-md-4 col-sm-6 col-xs-12 gallery-col ' + esc(it.category || 'cat-elite') + '">' +
              '<div class="gallery-card">' +
                '<img class="gallery-card-img" src="' + esc(it.image_url) + '" alt="' + esc(it.title) + '" loading="lazy" decoding="async">' +
                '<a href="' + esc(it.image_url) + '" data-rel="prettyPhoto[gal]" title="' + esc(it.title + (it.description ? ': ' + it.description : '')) + '">' +
                  '<div class="gallery-card-overlay">' +
                    '<span class="gallery-badge">' + esc(it.badge_label || 'Academy') + '</span>' +
                    '<h4 class="gallery-card-title">' + esc(it.title) + '</h4>' +
                    '<p class="gallery-card-desc">' + esc(it.description || '') + '</p>' +
                    '<span class="gallery-zoom-icon"><i class="fa fa-search-plus"></i></span>' +
                  '</div>' +
                '</a>' +
              '</div>' +
            '</div>'
          );
        }).join('');
      } else {
        grid.innerHTML = emptyStateBox('fa-picture-o', 'No Gallery Photos Yet', 'Photos will appear here once added.');
      }

      reinitPrettyPhoto();
      if (window.jQuery) {
        var $grid = window.jQuery(grid);
        if (window.jQuery.fn.isotope) {
          if ($grid.data('isotope')) {
            $grid.isotope('reloadItems').isotope({ layoutMode: 'fitRows', filter: '*' });
          } else if (window.jQuery.fn.imagesLoaded) {
            $grid.imagesLoaded(function () {
              $grid.isotope({ itemSelector: '.gallery-col', layoutMode: 'fitRows' });
            });
          }
        }
      }
    }).catch(function () {});
  }

  // -------------------------------------------------------------------------
  // 6. SPONSORS PAGE (sponsors.html)
  // -------------------------------------------------------------------------
  function hydrateSponsorsPage() {
    var wrap = document.getElementById('dynamic-sponsors-list');
    if (!wrap) return;

    apiGet('resource=sponsors').then(function (res) {
      var list = Array.isArray(res.data) ? res.data : [];

      if (list.length > 0) {
        wrap.innerHTML = list.map(function (sp) {
          var contribItems = String(sp.contribution_summary || '')
            .split(/[,;\n]+/)
            .map(function (s) { return s.trim(); })
            .filter(Boolean);
          var listHtml = contribItems.length
            ? '<ul class="icon-list" style="margin:14px 0 0; columns:2; -webkit-columns:2;">' +
                contribItems.map(function (c) {
                  return '<li><i class="fa fa-check-circle" style="color:#16a34a;"></i> ' + esc(c) + '</li>';
                }).join('') +
              '</ul>'
            : '';
          var siteBtn = sp.website_url
            ? '<a href="' + esc(sp.website_url) + '" target="_blank" rel="noopener" class="btn btn-submit-green"><i class="fa fa-external-link"></i> Visit Sponsor</a>'
            : '';

          return (
            '<div class="row" style="background:#ffffff; border:1px solid #e2e8f0; border-top:4px solid #16a34a; padding:26px; margin-bottom:24px; box-shadow:0 6px 20px rgba(0,0,0,0.05);">' +
              '<div class="col-md-5" style="margin-bottom:16px;">' +
                '<img src="' + esc(sp.logo_url || 'images/client/sponsorship-group.jpg') + '" alt="' + esc(sp.name) + '" class="img-responsive" style="width:100%; max-height:320px; object-fit:cover; border:1px solid #e2e8f0;">' +
              '</div>' +
              '<div class="col-md-7">' +
                '<span class="program-badge accent" style="margin-bottom:10px;">' + esc(sp.tier || 'Official Sponsor') + '</span>' +
                '<h3 style="font-weight:800; color:#0f172a; margin-top:5px; font-size:24px;">' + esc(sp.name) + '</h3>' +
                '<p style="font-size:14.5px; color:#334155; line-height:1.75;">' + esc(sp.description || '') + '</p>' +
                listHtml +
                '<div style="margin-top:20px; display:flex; gap:12px; flex-wrap:wrap;">' +
                  siteBtn +
                  '<a href="/equipment#owned" class="btn btn-submit-green"><i class="fa fa-futbol-o"></i> View Equipment Photos</a>' +
                  '<a href="/equipment#required" class="btn btn-submit-orange"><i class="fa fa-exclamation-triangle"></i> Missing Equipment Needs</a>' +
                '</div>' +
              '</div>' +
            '</div>'
          );
        }).join('');
      } else {
        wrap.innerHTML = emptyStateBox('fa-heart', 'Become Our Official Sponsor', 'Partner with Arusha Dream Football Centre to support youth football.');
      }
    }).catch(function () {});
  }

  // -------------------------------------------------------------------------
  // 8. EQUIPMENT & UNIFORMS PAGE (equipment.html)
  // -------------------------------------------------------------------------
  function hydrateEquipmentPage() {
    var ownedEl    = document.getElementById('dynamic-equipment-owned');
    var reqEl      = document.getElementById('dynamic-equipment-required');
    var uniformsEl = document.getElementById('dynamic-equipment-uniforms');
    if (!ownedEl && !reqEl && !uniformsEl) return;

    apiGet('resource=equipment').then(function (res) {
      var list = Array.isArray(res.data) ? res.data : [];

      var owned    = list.filter(function (x) { return x.status === 'owned'; });
      var required = list.filter(function (x) { return x.status === 'required'; });
      var uniforms = list.filter(function (x) { return x.status === 'uniform'; });

      if (ownedEl) {
        ownedEl.innerHTML = owned.length ? owned.map(function (it) {
          return (
            '<div class="col-md-4 col-sm-6" style="display:flex;">' +
              '<div class="equip-card" style="width:100%;">' +
                '<div class="equip-img-wrap">' +
                  '<span class="equip-status-badge">Owned to Date</span>' +
                  '<img src="' + esc(it.image_url || 'images/client/gear-match-football.jpg') + '" alt="' + esc(it.name) + '">' +
                '</div>' +
                '<div class="equip-card-body">' +
                  '<div class="equip-qty">' + esc(it.quantity_label || 'Owned') + '</div>' +
                  '<h4>' + esc(it.name) + '</h4>' +
                  '<p>' + esc(it.description || '') + '</p>' +
                '</div>' +
              '</div>' +
            '</div>'
          );
        }).join('') : emptyStateBox('fa-futbol-o', 'No Equipment Listed', 'Equipment items will appear here.');
      }

      if (reqEl) {
        reqEl.innerHTML = required.length ? required.map(function (it) {
          return (
            '<div class="col-md-4 col-sm-6" style="display:flex;">' +
              '<div class="equip-card required-card" style="width:100%;">' +
                '<div class="equip-img-wrap">' +
                  '<span class="equip-status-badge missing">Required (Missing)</span>' +
                  '<a href="' + esc(it.image_url || 'images/client/match-live-action.jpg') + '" data-rel="prettyPhoto[req]" title="' + esc(it.name) + '">' +
                    '<img src="' + esc(it.image_url || 'images/client/match-live-action.jpg') + '" alt="' + esc(it.name) + '">' +
                  '</a>' +
                '</div>' +
                '<div class="equip-card-body">' +
                  '<div class="equip-qty">' + esc(it.quantity_label || ('Priority: ' + it.priority)) + '</div>' +
                  '<h4>' + esc(it.name) + '</h4>' +
                  '<p>' + esc(it.description || '') + '</p>' +
                  '<a href="/sponsors#sponsor-inquiry" class="btn btn-sm btn-submit-orange" style="margin-top:auto;">Sponsor This Item</a>' +
                '</div>' +
              '</div>' +
            '</div>'
          );
        }).join('') : emptyStateBox('fa-check-circle', 'No Missing Equipment Requests', 'All current equipment needs are met.');
      }

      if (uniformsEl && uniforms.length) {
        uniformsEl.innerHTML = uniforms.map(function (it) {
          return (
            '<div class="col-md-4 col-sm-6" style="margin-bottom:25px;">' +
              '<div class="equip-card">' +
                '<div class="equip-img-wrap">' +
                  '<span class="equip-status-badge">' + esc(it.quantity_label || 'Official Uniform') + '</span>' +
                  '<img src="' + esc(it.image_url || 'images/client/sponsorship-handover.jpg') + '" alt="' + esc(it.name) + '">' +
                '</div>' +
                '<div class="equip-card-body">' +
                  '<h4>' + esc(it.name) + '</h4>' +
                  '<p>' + esc(it.description || '') + '</p>' +
                '</div>' +
              '</div>' +
            '</div>'
          );
        }).join('');
      }

      reinitPrettyPhoto();
    }).catch(function () {});
  }

  // -------------------------------------------------------------------------
  // 9. TEAM & TECHNICAL BENCH PAGE (team.html)
  // -------------------------------------------------------------------------
  function hydrateTeamPage() {
    var leadEl  = document.getElementById('dynamic-team-leadership');
    var benchEl = document.getElementById('dynamic-team-bench');
    var coachEl = document.getElementById('dynamic-team-coaches');
    var volEl   = document.getElementById('dynamic-team-volunteers');
    if (!leadEl && !benchEl && !coachEl && !volEl) return;

    apiGet('resource=team').then(function (res) {
      var list = Array.isArray(res.data) ? res.data : [];

      var leadership = list.filter(function (m) { return m.section === 'leadership'; });
      var bench      = list.filter(function (m) { return m.section === 'technical_bench'; });
      var coaches    = list.filter(function (m) { return m.section === 'coaches'; });
      var volunteers = list.filter(function (m) { return m.section === 'volunteers'; });

      if (leadEl) {
        leadEl.innerHTML = leadership.length ? leadership.map(function (m) {
          var cleanPhone = String(m.phone || '').replace(/[^0-9]/g, '');
          var btnHref = cleanPhone ? ('https://wa.me/' + cleanPhone) : '/contact';
          var btnLabel = cleanPhone ? 'WhatsApp Contact' : 'Contact Desk';
          return (
            '<div class="col-md-4 col-sm-6 column">' +
              '<div class="card">' +
                '<img class="img-responsive" src="' + esc(m.photo_url || 'images/client/ceo-matokeo-owden.jpg') + '" alt="' + esc(m.full_name) + '" style="width:100%; height:260px; object-fit:cover; object-position:center 18%;">' +
                '<div style="padding:15px;">' +
                  '<h4>' + esc(m.full_name) + '</h4>' +
                  '<p class="title">' + esc(m.role_title) + '</p>' +
                  '<p style="font-size:13px; color:#475569;">' + esc(m.bio || '') + '</p>' +
                  (m.phone ? '<p style="font-size:13px; font-weight:700; color:#16a34a;"><i class="fa fa-phone"></i> ' + esc(m.phone) + '</p>' : '') +
                  '<div class="center"><a href="' + esc(btnHref) + '" ' + (cleanPhone ? 'target="_blank"' : '') + ' class="button">' + btnLabel + '</a></div>' +
                '</div>' +
              '</div>' +
            '</div>'
          );
        }).join('') : emptyStateBox('fa-users', 'Leadership Profiles Coming Soon', 'Team profiles will appear here.');
      }

      if (benchEl && bench.length) {
        benchEl.innerHTML = bench.map(function (m, i) {
          return (
            '<div class="col-md-3 col-sm-6" style="display:flex;">' +
              '<div class="bench-role-card" style="width:100%;">' +
                '<h4>' + (i + 1) + '. ' + esc(m.role_title) + '</h4>' +
                '<div class="bench-role-person">' + esc(m.full_name) + '</div>' +
                '<p>' + esc(m.bio || '') + '</p>' +
              '</div>' +
            '</div>'
          );
        }).join('');
      }

      if (coachEl && coaches.length) {
        coachEl.innerHTML = coaches.map(function (m) {
          return (
            '<div class="col-md-3 col-sm-6">' +
              '<div class="bench-role-card" style="border-left-color:#ffcb05;">' +
                '<h4>' + esc(m.full_name) + '</h4>' +
                '<div class="bench-role-person">' + esc(m.role_title) + '</div>' +
                '<p>' + esc(m.bio || '') + '</p>' +
              '</div>' +
            '</div>'
          );
        }).join('');
      }

      if (volEl && volunteers.length) {
        volEl.innerHTML = volunteers.map(function (m) {
          return (
            '<div class="col-md-4 col-sm-6" style="margin-bottom:20px;">' +
              '<div class="bench-role-card">' +
                '<h4>' + esc(m.full_name) + '</h4>' +
                '<div class="bench-role-person">' + esc(m.role_title) + '</div>' +
                '<p>' + esc(m.bio || '') + '</p>' +
              '</div>' +
            '</div>'
          );
        }).join('');
      }
    }).catch(function () {});
  }

  // -------------------------------------------------------------------------
  // 10. JOIN PAGE (join.html) — Show logged-in applicant banner if authenticated
  // -------------------------------------------------------------------------
  function hydrateJoinPage() {
    var banner = document.getElementById('applicant-logged-in-banner');
    if (!banner) return;

    apiGet('resource=applicant_status').then(function (res) {
      if (res.logged_in && res.applicant) {
        banner.style.display = 'block';
        banner.innerHTML =
          '<div style="background:#f0fdf4; border:2px solid #16a34a; padding:20px; border-radius:8px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; margin-bottom:25px;">' +
            '<div>' +
              '<h4 style="margin:0 0 2px; color:#14532d; font-weight:800;"><i class="fa fa-check-circle" style="color:#16a34a;"></i> Signed in as ' + esc(res.applicant.full_name) + '</h4>' +
              '<p style="margin:0; font-size:13px; color:#166534;">' + esc(res.applicant.email) + '</p>' +
            '</div>' +
            '<div style="display:flex; gap:10px; flex-wrap:wrap;">' +
              '<a href="portal/applicant/dashboard.php" class="btn-submit-black" style="text-decoration:none; background:#16a34a;"><i class="fa fa-dashboard"></i> Open My Dashboard</a>' +
              '<a href="portal/applicant/apply.php" class="btn-submit-black" style="text-decoration:none;"><i class="fa fa-file-pdf-o"></i> Fill Application Form</a>' +
            '</div>' +
          '</div>';
      }
    }).catch(function () {});
  }

  function initAll() {
    hydrateSettings();
    hydrateHome();
    hydrateNewsPage();
    hydrateNewsDetail();
    hydrateMatchesPage();
    hydrateCentreCalendar();
    hydrateGalleryPage();
    hydrateSponsorsPage();
    hydrateEquipmentPage();
    hydrateTeamPage();
    hydrateJoinPage();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
