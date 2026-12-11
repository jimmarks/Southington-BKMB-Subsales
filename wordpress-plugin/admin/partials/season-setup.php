<?php
/**
 * "Set Up Season" Settings tab.
 *
 * Deliberately tiny: every Settings panel's PHP runs on every page load, so
 * this renders a few option reads and a button. All the real work lives in the
 * modal, whose steps load over AJAX (Subsales_Season_Setup).
 *
 * @package Subsales_Management
 * @since 3.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once SUBSALES_PLUGIN_PATH . 'includes/class-season-setup.php';

$season_setup_id = Subsales_Database::current_season_id();
$season_setup_label = '';
foreach ( Subsales_Database::get_seasons() as $season_setup_row ) {
    if ( intval( $season_setup_row['id'] ) === $season_setup_id ) {
        $season_setup_label = $season_setup_row['label'];
        break;
    }
}
$season_setup_last  = Subsales_Season_Setup::last_run_text();

// The roster is the one thing an admin has to prepare outside this screen, so
// the file to prepare is offered here rather than only inside step 3 - by the
// time they reach that step they have already committed to a sitting.
global $wpdb;
// Active only. Someone who left is kept as inactive so their old orders still
// resolve to a name, but they have not "carried over" and counting them here
// disagreed with the roster count inside step 3.
$season_setup_parents = Subsales_Season_Setup::parent_ids();
$season_setup_people = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ss_team_members WHERE status = 'active'"
    . ( $season_setup_parents ? ' AND id NOT IN (' . implode( ',', $season_setup_parents ) . ')' : '' ) );
$season_setup_teams  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ss_teams" );
$season_setup_steps = Subsales_Season_Setup::step_labels();
$season_setup_nonce = wp_create_nonce( Subsales_Season_Setup::NONCE );
?>

<h2 style="margin-top:18px">&#127793; Set Up Season</h2>
<p style="max-width:70ch">
    Everything you need to do to get a new year of the sub sale running &mdash; in order, in one place.
    You can open this any time: it always shows what's set up right now, so it also works as a
    mid-season check that nothing is missing.
</p>

<div class="subsales-status-card" style="max-width:70ch">
    <div class="subsales-card-header">
        <span class="subsales-card-icon">&#128197;</span>
        <div class="subsales-card-title">
            <h3>Current season</h3>
        </div>
    </div>
    <div style="padding:20px">
        <p style="margin-top:0;font-size:15px">
            <strong><?php echo $season_setup_label !== '' ? esc_html( $season_setup_label ) : 'No season started yet'; ?></strong>
        </p>
        <p class="description" style="margin-bottom:16px">
            <?php if ( $season_setup_last ) : ?>
                Setup last run: <?php echo esc_html( $season_setup_last ); ?>
            <?php else : ?>
                Setup has not been run yet.
            <?php endif; ?>
        </p>
        <div class="subsales-roster-prep">
            <h4>Start with the roster</h4>
            <?php if ( $season_setup_people > 0 ) : ?>
                <p>
                    <strong><?php echo esc_html( number_format_i18n( $season_setup_people ) ); ?></strong>
                    seller<?php echo 1 === $season_setup_people ? '' : 's'; ?> carried over from last year.
                    Step 3 is a check of who is coming back &mdash; untick whoever has left and paste in
                    the new ones. Send this sheet to the band director first if you need it filled in:
                    name, phone and email, one per line.
                </p>
                <p>
                    <a class="button" href="<?php echo esc_url( wp_nonce_url(
                        admin_url( 'admin-post.php?action=subsales_roster_export' ),
                        'subsales_roster_export'
                    ) ); ?>">Download the seller sheet</a>
                    <a class="button-link" style="margin-left:10px" href="<?php echo esc_url( wp_nonce_url(
                        admin_url( 'admin-post.php?action=subsales_roster_template' ),
                        'subsales_roster_template'
                    ) ); ?>">or a blank one</a>
                </p>
            <?php else : ?>
                <p>
                    Step 3 asks who is selling this year. Send this sheet to the band director to
                    fill in &mdash; name, phone and email, one per line &mdash; then paste it back in.
                </p>
                <p>
                    <a class="button" href="<?php echo esc_url( wp_nonce_url(
                        admin_url( 'admin-post.php?action=subsales_roster_template' ),
                        'subsales_roster_template'
                    ) ); ?>">Download a blank seller sheet</a>
                </p>
            <?php endif; ?>
        </div>

        <p style="margin-bottom:0">
            <button type="button" class="button button-primary button-hero" id="subsales-newseason-open">
                Set Up Season
            </button>
        </p>
    </div>
</div>

<?php
$ssw        = Subsales_Season_Setup::signup_window();
$ssw_open   = Subsales_Season_Setup::signups_open();
$ssw_label  = Subsales_Season_Setup::signup_close_label();
$ssw_action = admin_url( 'admin-post.php' );
$ssw_value  = '' !== $ssw['close_at'] ? str_replace( ' ', 'T', $ssw['close_at'] ) : '';
?>
<div class="subsales-status-card" style="max-width:70ch;margin-top:16px" id="subsales-signup-window">
    <div class="subsales-card-header">
        <span class="subsales-card-icon">&#9203;</span>
        <div class="subsales-card-title"><h3>Kid sign-ups</h3></div>
    </div>
    <div style="padding:20px">
        <p style="margin-top:0;font-size:15px">
            <?php if ( 'closed' === $ssw['manual'] ) : ?>
                <strong style="color:#b32d2e">Closed</strong> &mdash; closed by hand.
            <?php elseif ( 'open' === $ssw['manual'] ) : ?>
                <strong style="color:#0f5132">Open</strong> &mdash; reopened by hand<?php echo $ssw_label ? ', past the ' . esc_html( $ssw_label ) . ' deadline' : ''; ?>.
            <?php elseif ( ! $ssw_open ) : ?>
                <strong style="color:#b32d2e">Closed</strong> &mdash; closed <?php echo esc_html( $ssw_label ); ?>.
            <?php elseif ( $ssw_label ) : ?>
                <strong style="color:#0f5132">Open</strong> &mdash; closes <?php echo esc_html( $ssw_label ); ?>.
            <?php else : ?>
                <strong style="color:#0f5132">Open</strong> &mdash; no closing time set.
            <?php endif; ?>
        </p>
        <p class="description" style="max-width:62ch">
            After sign-ups close, kids can still look up their days to switch teams or drop a day, but cannot add a
            new day or start a new team. You can still add a late kid from the Users page. The driver sign-up is not affected.
        </p>
        <form method="post" action="<?php echo esc_url( $ssw_action ); ?>" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin:14px 0">
            <?php wp_nonce_field( 'subsales_signup_window' ); ?>
            <input type="hidden" name="action" value="subsales_signup_window" />
            <input type="hidden" name="op" value="schedule" />
            <label>
                <span style="display:block;font-weight:600;margin-bottom:4px">Close sign-ups at (Eastern time)</span>
                <input type="datetime-local" name="close_at" value="<?php echo esc_attr( $ssw_value ); ?>" />
            </label>
            <button type="submit" class="button button-primary">Save closing time</button>
            <?php if ( $ssw_value ) : ?>
                <button type="submit" name="clear" value="1" class="button-link">Remove closing time</button>
            <?php endif; ?>
        </form>
        <form method="post" action="<?php echo esc_url( $ssw_action ); ?>" style="display:flex;gap:10px;flex-wrap:wrap">
            <?php wp_nonce_field( 'subsales_signup_window' ); ?>
            <input type="hidden" name="action" value="subsales_signup_window" />
            <?php if ( $ssw_open ) : ?>
                <button type="submit" name="op" value="close" class="button">Close sign-ups now</button>
            <?php else : ?>
                <button type="submit" name="op" value="open" class="button">Reopen sign-ups</button>
            <?php endif; ?>
            <?php if ( '' !== $ssw['manual'] ) : ?>
                <button type="submit" name="op" value="auto" class="button-link">Go back to the closing time</button>
            <?php endif; ?>
        </form>
    </div>
</div>

<div id="subsales-newseason-modal" class="subsales-newseason-modal" style="display:none" role="dialog" aria-modal="true" aria-label="Set Up Season">
    <div class="subsales-newseason-modal-content">
        <div class="subsales-newseason-modal-header">
            <div class="subsales-newseason-modal-title">
                <h2>Set Up Season</h2>
                <button type="button" class="subsales-newseason-modal-close" aria-label="Close">&times;</button>
            </div>
            <ol class="subsales-newseason-progress">
                <?php foreach ( $season_setup_steps as $season_setup_n => $season_setup_text ) : ?>
                    <li>
                        <button type="button" class="subsales-newseason-progress-step" data-goto="<?php echo intval( $season_setup_n ); ?>">
                            <span class="subsales-newseason-progress-num"><?php echo intval( $season_setup_n ); ?></span>
                            <span class="subsales-newseason-progress-label"><?php echo esc_html( $season_setup_text ); ?></span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>

        <div class="subsales-newseason-modal-body">
            <p>Loading&hellip;</p>
        </div>

        <div class="subsales-newseason-modal-footer">
            <button type="button" class="button subsales-newseason-back">&larr; Back</button>
            <div class="subsales-newseason-msg" aria-live="polite"></div>
            <button type="button" class="button subsales-newseason-modal-close">Close</button>
            <button type="button" class="button button-primary subsales-newseason-next">Next &rarr;</button>
        </div>
    </div>
</div>

<script>
(function($){
    var TOTAL = <?php echo intval( Subsales_Season_Setup::TOTAL_STEPS ); ?>;
    var NONCE = <?php echo wp_json_encode( $season_setup_nonce ); ?>;
    var $modal = $('#subsales-newseason-modal');
    var $body  = $modal.find('.subsales-newseason-modal-body');
    var $msg   = $modal.find('.subsales-newseason-msg');
    var step   = 1;
    var moved  = false;

    function say(text, isError) {
        $msg.text(text || '').toggleClass('is-error', !!isError);
    }

    function paint() {
        $modal.find('.subsales-newseason-progress-step')
            .removeClass('is-current')
            .filter('[data-goto="' + step + '"]').addClass('is-current');
        $modal.find('.subsales-newseason-back').prop('disabled', step <= 1);
        $modal.find('.subsales-newseason-next').prop('disabled', step >= TOTAL);
        $body.scrollTop(0);
    }

    function load(n, extra) {
        step = Math.max(1, Math.min(TOTAL, n));
        paint();
        $body.html('<p>Loading&hellip;</p>');
        $.post(ajaxurl, $.extend({
            action: 'subsales_season_setup_step',
            step: step,
            nonce: NONCE
        }, extra || {}))
        .done(function(r){
            if (r && r.success) {
                $body.html(r.data.html);
            } else {
                $body.html('<p>Sorry, that step could not be loaded.</p>');
            }
        })
        .fail(function(){ $body.html('<p>Sorry, that step could not be loaded.</p>'); });
    }

    $('#subsales-newseason-open').on('click', function(){
        // Move out of the (hidden) tab panel so the fixed overlay is never
        // trapped in an ancestor's stacking/display context.
        if (!moved) { $('body').append($modal); moved = true; }
        $modal.show();
        say('');
        load(step);
    });

    // Opened from elsewhere (the Users page's Import Data) straight onto a
    // step, so there is one import for kids rather than two.
    var wanted = parseInt(new URLSearchParams(window.location.search).get('season_step'), 10);
    if (wanted >= 1 && wanted <= TOTAL) {
        step = wanted;
        $(function(){ $('#subsales-newseason-open').trigger('click'); });
    }

    function close() { $modal.hide(); say(''); }

    // Scoped strictly to this modal - the campaigns page binds close-on-click to
    // '.subsales-modal-close, .subsales-modal', which we deliberately do not use.
    $modal.on('click', '.subsales-newseason-modal-close', close);
    $modal.on('click', function(e){ if (e.target === this) close(); });
    $(document).on('keydown.subsalesNewSeason', function(e){
        if (e.key === 'Escape' && $modal.is(':visible')) close();
    });

    $modal.on('click', '.subsales-newseason-back', function(){ say(''); load(step - 1); });
    $modal.on('click', '.subsales-newseason-next', function(){ say(''); load(step + 1); });
    $modal.on('click', '.subsales-newseason-progress-step', function(){
        say('');
        load(parseInt($(this).data('goto'), 10) || 1);
    });

    // Step 3's seller list. Most of a roster carries over, so the common edit
    // is unticking a handful - but a whole team leaving makes "none then tick
    // who is back" the faster way round.
    $modal.on('click', '.js-students-all, .js-students-none', function(){
        var on = $(this).hasClass('js-students-all');
        $body.find('.subsales-students-list input[type="checkbox"]').prop('checked', on);
    });

    // Step 2's sale-day list. Delegated, so it survives every re-render.
    function paintDays() {
        $body.find('.js-newseason-noday').toggle(!$body.find('.js-newseason-datelist').children().length);
    }

    // Adds one day to the list. Returns false if it was already there, so the
    // range add can report how many it actually added.
    function addDay(date) {
        var $list = $body.find('.js-newseason-datelist');
        // .val() sets the property, never the attribute, so an attribute
        // selector would not see a single row this function added.
        var clash = $list.find('input[name="dates[]"]').filter(function(){
            return $(this).val() === date;
        }).length;
        if (clash) { return false; }

        var label = new Date(date + 'T00:00:00')
            .toLocaleDateString(undefined, { weekday:'short', month:'short', day:'numeric', year:'numeric' });
        var $row = $('<li><input type="hidden" name="dates[]" /><span></span>' +
            '<button type="button" class="button-link js-newseason-removedate">Remove</button></li>');
        $row.find('input').val(date);
        $row.find('span').text(label);

        // ISO dates sort as plain strings, so keep the list in date order.
        var $after = $list.children().filter(function(){
            return $(this).find('input').val() > date;
        }).first();
        if ($after.length) { $row.insertBefore($after); } else { $list.append($row); }
        return label;
    }

    // The weekday filter only means anything across a range.
    $modal.on('input change', '.js-newseason-datefield-to', function(){
        $body.find('.js-newseason-weekdays').toggle(!!$(this).val());
    });

    $modal.on('click', '.js-newseason-adddate', function(){
        var $from = $body.find('.js-newseason-datefield');
        var $to   = $body.find('.js-newseason-datefield-to');
        var from  = $from.val();            // <input type="date"> - always YYYY-MM-DD
        var to    = $to.val();
        if (!from) { say('Pick a date first.', true); return; }

        if (!to) {
            var label = addDay(from);
            if (label === false) { say('That day is already on the list.', true); return; }
            $from.val('');
            say('Added ' + label + '. Click "Save the sale days" when the list is right.');
            paintDays();
            return;
        }

        if (to < from) { say('The second date is before the first one.', true); return; }

        var wanted = {};
        $body.find('.js-newseason-weekday:checked').each(function(){ wanted[$(this).val()] = true; });
        if (!Object.keys(wanted).length) { say('Tick at least one day of the week.', true); return; }

        // Walk the range in UTC so a daylight-saving change cannot skip or
        // repeat a day.
        var cursor = new Date(from + 'T00:00:00Z');
        var last   = new Date(to + 'T00:00:00Z');
        var added = 0, skipped = 0, guard = 0;
        while (cursor <= last && guard++ < 400) {
            if (wanted[String(cursor.getUTCDay())]) {
                if (addDay(cursor.toISOString().slice(0, 10)) === false) { skipped++; } else { added++; }
            }
            cursor.setUTCDate(cursor.getUTCDate() + 1);
        }

        $from.val('');
        $to.val('').trigger('change');
        if (!added && !skipped) {
            say('No days in that range matched the days of the week you ticked.', true);
        } else {
            say('Added ' + added + ' day' + (added === 1 ? '' : 's')
                + (skipped ? ' (' + skipped + ' already on the list)' : '')
                + '. Click "Save the sale days" when the list is right.');
        }
        paintDays();
    });

    $modal.on('click', '.js-newseason-removedate', function(){
        $(this).closest('li').remove();
        say('Removed from the list. Click "Save the sale days" to apply it.');
        paintDays();
    });

    // Saving with a date still sitting in the picker used to post an empty list
    // and come back "0 sale day(s) added, 0 removed" - the picker is outside the
    // form and has no name, so nothing went with it. Add it first, and refuse to
    // post an empty list at all rather than reporting a no-op as a result.
    $modal.on('submit', 'form[data-op="sales_days"]', function(e){
        if ($body.find('.js-newseason-datefield').val()) {
            $body.find('.js-newseason-adddate').trigger('click');
        }
        if (!$body.find('.js-newseason-datelist').children().length) {
            e.preventDefault();
            e.stopImmediatePropagation();
            say('Add at least one sale day first - pick a date and click Add.', true);
        }
    });

    // Every step's action is a <form data-op="...">, so one handler covers them all.
    $modal.on('submit', 'form[data-op]', function(e){
        e.preventDefault();
        var form = this;
        var $submit = $(form).find('[type="submit"]').prop('disabled', true);
        var fd = new FormData(form);
        fd.append('action', 'subsales_season_setup_save');
        fd.append('op', $(form).data('op'));
        fd.append('nonce', NONCE);
        say('Working…');
        $.ajax({ url: ajaxurl, method: 'POST', data: fd, processData: false, contentType: false })
        .done(function(r){
            var d = (r && r.data) || {};
            if (d.html) { $body.html(d.html); $body.scrollTop(0); }
            say(d.message || (r && r.success ? 'Saved.' : 'Something went wrong.'), !(r && r.success));
        })
        .fail(function(){ say('Something went wrong. Please try again.', true); })
        .always(function(){ $submit.prop('disabled', false); });
    });

    paint();
})(jQuery);
</script>
