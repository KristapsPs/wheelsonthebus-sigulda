<?php
/**
 * Moduļa HTML veidne. Izsauc tikai no Sigulda_Transports::render_shortcode().
 * Mainīgie: $sig_tr_config (JSON virkne), $sig_tr_updated (datums).
 *
 * @package Sigulda_Transports
 */

defined( 'ABSPATH' ) || exit;
?>
<section id="sigulda-transport-app" class="sig-tr-root" aria-label="Sabiedriskais transports Siguldas novadā" data-config="<?php echo esc_attr( $sig_tr_config ); ?>">
      <div class="sig-tr-wrap">

        <!-- Augšējais filtru un brauciena plānošanas panelis -->
        <div class="sig-tr-filter-card">
          <div class="sig-tr-top-bar">
            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
              <h2 style="margin:0; font-size:16.5px; font-weight:700;">Brauciena plānotājs un maršrutu filtri</h2>
              <span class="sig-tr-live-badge">
                <span class="sig-tr-pulse-dot"></span>
                <span id="sig-tr-context-label">Visas dienas</span>
              </span>
            </div>
            <div class="sig-tr-when" role="group" aria-label="Brauciena laiks">
              <label for="sig-tr-time" class="sig-tr-when-lbl">Laiks</label>
              <input type="time" id="sig-tr-time" class="sig-tr-time-input" step="300">
              <button type="button" id="sig-tr-now" class="sig-tr-time-btn is-active">Tagad</button>
            </div>
          </div>

          <div class="sig-tr-planner-grid">
            <div>
              <label for="sig-tr-from" class="sig-tr-label">No pieturas</label>
              <div class="sig-tr-field">
                <svg class="sig-tr-field-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#f36613" stroke-width="2.5"><circle cx="12" cy="12" r="7"></circle></svg>
                <select id="sig-tr-from" class="sig-tr-select"></select>
                <span class="sig-tr-chevron">▾</span>
              </div>
            </div>

            <div class="sig-tr-swap-cell">
              <button type="button" id="sig-tr-swap" class="sig-tr-swap-btn" title="Samainīt pieturas vietām" aria-label="Samainīt pieturas vietām">⇄</button>
            </div>

            <div>
              <label for="sig-tr-to" class="sig-tr-label">Uz pieturu</label>
              <div class="sig-tr-field">
                <svg class="sig-tr-field-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#463229" stroke-width="2.2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                <select id="sig-tr-to" class="sig-tr-select"></select>
                <span class="sig-tr-chevron">▾</span>
              </div>
            </div>

            <div>
              <button type="button" id="sig-tr-reset" class="sig-tr-reset-btn">Notīrīt</button>
            </div>

            <div class="sig-tr-search-cell">
              <label for="sig-tr-search" class="sig-tr-label">Meklēt maršruta numuru vai pieturu</label>
              <div class="sig-tr-field">
                <svg class="sig-tr-field-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"></circle><line x1="20" y1="20" x2="16.2" y2="16.2"></line></svg>
                <input type="text" id="sig-tr-search" class="sig-tr-input" placeholder="Piem., 3113, Mālpils, Krimuldas vidusskola..." autocomplete="off" />
                <button type="button" id="sig-tr-clear-search" class="sig-tr-clear-x" aria-label="Notīrīt">✕</button>
              </div>
            </div>
          </div>

          <div id="sig-tr-ab-summary" class="sig-tr-ab-summary" role="status">
            <div id="sig-tr-ab-text"></div>
            <button type="button" id="sig-tr-ab-clear" class="sig-tr-btn-outline" style="padding:4px 10px; font-size:12px;">Notīrīt posmu</button>
          </div>

          <div class="sig-tr-filters-row">
            <div class="sig-tr-pill-bar" role="group" aria-label="Dienu filtrs">
              <button type="button" class="sig-tr-day-pill is-active" data-day="all">Visas dienas</button>
              <button type="button" class="sig-tr-day-pill" data-day="weekday">Darba dienas (Pr–Pk)</button>
              <button type="button" class="sig-tr-day-pill" data-day="weekend">Brīvdienas (S–Sv)</button>
              <button type="button" class="sig-tr-day-pill" data-day="holiday">Skolēnu brīvdienas</button>
            </div>

            <div class="sig-tr-pill-bar" id="sig-tr-cat-bar" role="group" aria-label="Maršrutu kategorijas">
              <button type="button" class="sig-tr-cat-pill is-active" data-cat="vtu">Visi VTU maršruti</button>
              <button type="button" class="sig-tr-cat-pill" data-cat="city">Pilsēta</button>
              <button type="button" class="sig-tr-cat-pill" data-cat="parish">Pagasti</button>
              <button type="button" class="sig-tr-cat-pill" data-cat="regional">Rīga un reģions</button>
              <button type="button" class="sig-tr-cat-pill" data-cat="school">Skolas dienu reisi</button>
            </div>
          </div>

          <div id="sig-tr-holiday-alert" class="sig-tr-holiday-alert">
            <strong>Skolēnu brīvdienu režīms:</strong> rādīti darba dienu reisi un speciālie brīvdienu reisi (piem., Nr. 5087, 6645, 6876). Skolas dienu reisi un skolēnu autobusi šajā laikā nekursē.
          </div>
          <div class="sig-tr-data-note">
            Sabiedriskā transporta laiki: <a href="https://data.gov.lv/dati/lv/dataset/atd-gtfs" target="_blank" rel="noopener noreferrer">ATD atvērtie dati (GTFS) ↗</a>; maršrutiem 3117 un 5624 - sigulda.lv PDF. Skolēnu autobusi: <a href="https://sigulda.lv/sabiedriba/satiksme/skolenu-autobusu-marsruti/" target="_blank" rel="noopener noreferrer">sigulda.lv grafiki ↗</a>. Dati atjaunoti: <?php echo esc_html( $sig_tr_updated ); ?>.
          </div>
        </div>

        <!-- Mobilais pārslēdzējs [ Saraksts | Karte ] -->
        <div class="sig-tr-mob-switch" role="tablist" aria-label="Mobilā skata izvēlne">
          <button type="button" class="sig-tr-mob-tab is-active" data-mob-view="schedule">Saraksts</button>
          <button type="button" class="sig-tr-mob-tab" data-mob-view="map">Karte</button>
        </div>

        <!-- Divu kolonnu darba virsma -->
        <div class="sig-tr-main-grid">

          <!-- Kreisā kolonna: Ritināms maršrutu saraksts -->
          <aside class="sig-tr-sidebar" id="sig-tr-sidebar-col" aria-label="Maršrutu saraksts">
            <h2 style="margin:0 0 10px; font-size:15.5px; font-weight:700;">Pieejamie maršruti</h2>
            <div class="sig-tr-mode-switch" role="tablist" aria-label="Transporta veids">
              <button type="button" class="sig-tr-mode-btn is-active" data-mode="public">Sabiedriskais transports <span id="sig-tr-mode-count-public"></span></button>
              <button type="button" class="sig-tr-mode-btn" data-mode="school">Skolēnu autobusi <span id="sig-tr-mode-count-school"></span></button>
            </div>
            <div id="sig-tr-area-bar" class="sig-tr-pill-bar" style="display:none; margin:0 0 12px;"></div>
            <div style="display:flex; align-items:center; justify-content:space-between;">
              <h3 id="sig-tr-list-title" style="margin:0; font-size:13px; font-weight:700; color:var(--sig-muted);"></h3>
              <span id="sig-tr-route-count" style="font-size:12px; font-weight:600; color:var(--sig-muted);"></span>
            </div>
            <div id="sig-tr-route-list" class="sig-tr-route-list"></div>
          </aside>

          <!-- Labā kolonna: Kustības laiki un interaktīvā karte -->
          <div class="sig-tr-workspace">

            <!-- Kustības saraksta panelis -->
            <div class="sig-tr-panel" id="sig-tr-schedule-panel">
              <div style="display:flex; flex-wrap:wrap; align-items:flex-start; justify-content:space-between; gap:12px;">
                <div>
                  <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin-bottom:5px;">
                    <span id="sig-tr-active-num" class="sig-tr-num" style="background:var(--sig-orange); color:#fff; border-color:var(--sig-orange);"></span>
                    <span id="sig-tr-active-carrier" style="font-size:12.5px; font-weight:600; color:var(--sig-muted);"></span>
                  </div>
                  <h2 id="sig-tr-active-title" style="margin:0; font-size:clamp(18px, 2.2vw, 23px); font-weight:700; letter-spacing:-0.015em;">
                  </h2>
                  <p id="sig-tr-active-desc" style="margin:5px 0 0; font-size:13.5px; color:var(--sig-muted); max-width:680px;"></p>
                </div>

                <div style="display:flex; align-items:center; gap:8px;">
                  <button type="button" id="sig-tr-print" class="sig-tr-btn-outline">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                    <span>Drukāt</span>
                  </button>
                </div>
              </div>

              <div id="sig-tr-route-notice" style="display:none;"></div>
              <div id="sig-tr-dir-tabs" class="sig-tr-dir-tabs"></div>

              <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; margin-top:16px; padding-top:14px; border-top:1px solid var(--sig-border);">
                <div>
                  <h3 id="sig-tr-schedule-heading" style="margin:0; display:inline; font-size:14px; font-weight:700;">Izvēlieties atiešanas laiku</h3>
                  <span id="sig-tr-ab-pill" style="display:none; margin-left:8px; font-size:12px; font-weight:700; background:var(--sig-green-bg); color:var(--sig-green-text); padding:2px 8px; border-radius:999px;"></span>
                </div>

                <div class="sig-tr-segmented" role="tablist" aria-label="Saraksta skats">
                  <button type="button" class="sig-tr-seg-btn is-active" data-view="timeline">Reisa laika josla</button>
                  <button type="button" class="sig-tr-seg-btn" data-view="matrix">Pilnā laiku tabula</button>
                </div>
              </div>

              <div id="sig-tr-timeline-block">
                <div id="sig-tr-chips" class="sig-tr-chips"></div>
                <div id="sig-tr-trip-meta" style="margin-top:10px; font-size:12.5px; color:var(--sig-muted); display:flex; flex-wrap:wrap; justify-content:space-between; gap:8px;"></div>
                <div id="sig-tr-timeline-rows" style="margin-top:6px;"></div>
              </div>

              <div id="sig-tr-matrix-block" style="display:none;">
                <div id="sig-tr-matrix-container" class="sig-tr-matrix-wrap"></div>
              </div>
            </div>

            <!-- Interaktīvā pieturu un maršrutu karte -->
            <div class="sig-tr-panel" id="sig-tr-map-panel">
              <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; margin-bottom:12px;">
                <div>
                  <h3 style="margin:0; font-size:15.5px; font-weight:700;">Maršruta un pieturu karte</h3>
                  <p style="margin:2px 0 0; font-size:12.5px; color:var(--sig-muted);">Uzklikšķiniet uz pieturas, lai redzētu visus maršrutus un nākamos atiešanas laikus tajā.</p>
                </div>
                <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
                  <button type="button" id="sig-tr-locate" class="sig-tr-btn-outline sig-tr-locate-btn"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v3M12 19v3M2 12h3M19 12h3"></path></svg>Mana atrašanās vieta</button>
                  <div class="sig-tr-segmented" role="group" aria-label="Kartes slānis">
                    <button type="button" class="sig-tr-seg-btn is-active" data-layer="selected">Izvēlētais maršruts</button>
                    <button type="button" class="sig-tr-seg-btn" data-layer="all">Viss tīkls</button>
                  </div>
                </div>
              </div>

              <div id="sig-tr-near" class="sig-tr-near" hidden aria-live="polite"></div>
              <div class="sig-tr-map-box">
                <div id="sig-tr-map" class="sig-tr-map-canvas" aria-label="Interaktīvā maršrutu karte"></div>
              </div>

              <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; margin-top:10px;">
                <div style="display:flex; flex-wrap:wrap; gap:16px; font-size:12px; color:var(--sig-muted);">
                  <span style="display:inline-flex; align-items:center; gap:6px;"><span style="width:18px; height:4px; border-radius:4px; background:#f36613; display:inline-block;"></span>Sabiedriskais transports</span>
                  <span style="display:inline-flex; align-items:center; gap:6px;"><span style="width:18px; height:4px; border-radius:4px; background:#1f6f64; display:inline-block;"></span>Skolēnu autobuss</span>
                  <span style="display:inline-flex; align-items:center; gap:6px;"><span style="width:10px; height:10px; border-radius:99px; border:2.5px solid #463229; background:#fff; display:inline-block;"></span>Pietura</span>
                </div>
                <a class="sig-tr-btn-outline" href="https://geo.sigulda.lv/marsruti/" target="_blank" rel="noopener noreferrer" style="text-decoration:none;">Skolēnu autobusi reāllaikā ↗</a>
              </div>
              <p id="sig-tr-map-caption" style="margin:8px 0 0; font-size:12px; color:var(--sig-muted);"></p>
            </div>

          </div>
        </div>
      </div>

      <div id="sig-tr-toast" class="sig-tr-toast" role="status" aria-live="polite"></div>
    </section>
