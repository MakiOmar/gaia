<?php
/**
 * Template Name: Entry form
 * Template Post Type: page
 *
 * The design's five-step entry form: the same markup, styles and behaviour as the
 * static page, with the design's own entry.css and entry.js. The step chrome, the
 * word limits, the fee arithmetic and the draft handling are the design's, not a
 * rewrite; the theme only supplies the header, the banner and the footer around it.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();

	get_template_part( 'parts/components/breadcrumb' );
	get_template_part( 'parts/components/page-banner', null, array( 'lead' => ggaia_page_lead() ) );
	?>
<div class="work">
<div class="bar"><div><strong id="ref"></strong><small id="saved" role="status"><?php esc_html_e( 'Saved in this browser', 'ggaia' ); ?></small></div><div class="utilities"><button id="save"><?php esc_html_e( 'Save & continue later', 'ggaia' ); ?></button><button id="restore"><?php esc_html_e( 'Open draft', 'ggaia' ); ?></button><input hidden type="file" id="source" accept=".json"><button id="clear"><?php esc_html_e( 'Clear draft', 'ggaia' ); ?></button></div></div>
<p id="notice" role="status"><?php esc_html_e( 'Your answers are saved in this browser as you type. Reattach the evidence file after reopening. Submitting sends the entry to the award team.', 'ggaia' ); ?></p>
<div id="steps" aria-label="Application steps"></div>
<small id="progressLabel"></small><progress id="meter" max="5" value="1" aria-label="Current step"></progress>
<div id="switcher"><label><?php esc_html_e( 'Current project', 'ggaia' ); ?><select id="which"></select></label><button id="add"><?php esc_html_e( '+ Add another entry', 'ggaia' ); ?></button><button id="remove"><?php esc_html_e( 'Remove project', 'ggaia' ); ?></button></div>
<form id="entry" novalidate>
<section>
<h2><?php esc_html_e( 'Organization information', 'ggaia' ); ?></h2><p><?php esc_html_e( 'Use your organization’s official name as it should appear on the award. All fields are required unless marked optional.', 'ggaia' ); ?></p>
<div class="fields">
<label><?php esc_html_e( 'Organization name', 'ggaia' ); ?><input required name="organization" autocomplete="organization"></label>
<label for="country-search"><?php esc_html_e( 'Country', 'ggaia' ); ?><input required name="country" id="country-value" class="country-value" autocomplete="country-name" tabindex="-1" aria-hidden="true"><span class="country-picker"><input id="country-search" class="country-search" type="text" role="combobox" aria-haspopup="listbox" aria-autocomplete="list" aria-expanded="false" aria-controls="country-list" aria-required="true" autocomplete="off" spellcheck="false" autocapitalize="none" autocorrect="off"><ul id="country-list" class="country-list" role="listbox" hidden></ul><span id="country-status" class="country-status" role="status" aria-live="polite"></span></span></label>
<label><?php esc_html_e( 'City', 'ggaia' ); ?><input required name="city" autocomplete="address-level2"></label>
<label><?php esc_html_e( 'Organization website', 'ggaia' ); ?><input required name="website" type="url" placeholder="https://example.org"></label>
<label><?php esc_html_e( 'Organization type', 'ggaia' ); ?><select required name="type"><option value=""><?php esc_html_e( 'Select type', 'ggaia' ); ?></option><option><?php esc_html_e( 'Private company', 'ggaia' ); ?></option><option><?php esc_html_e( 'Startup', 'ggaia' ); ?></option><option><?php esc_html_e( 'Government', 'ggaia' ); ?></option><option><?php esc_html_e( 'University or research institute', 'ggaia' ); ?></option><option><?php esc_html_e( 'Nonprofit', 'ggaia' ); ?></option><option><?php esc_html_e( 'Other', 'ggaia' ); ?></option></select></label>
<label><?php esc_html_e( 'Industry / sector', 'ggaia' ); ?><input required name="industry"></label>
<label><?php esc_html_e( 'Organization size (optional)', 'ggaia' ); ?><select name="size"><option value=""><?php esc_html_e( 'Select employee count', 'ggaia' ); ?></option><option><?php esc_html_e( '1 to 49', 'ggaia' ); ?></option><option><?php esc_html_e( '50 to 249', 'ggaia' ); ?></option><option><?php esc_html_e( '250 to 999', 'ggaia' ); ?></option><option><?php esc_html_e( '1,000 or more', 'ggaia' ); ?></option></select></label>
<label><?php esc_html_e( 'Organization logo (optional)', 'ggaia' ); ?><input type="file" id="logo" accept="image/png,image/jpeg,image/webp"><small><?php esc_html_e( 'PNG, JPG or WebP · Up to 30 MB', 'ggaia' ); ?></small></label>
</div></section>
<section hidden>
<h2><?php esc_html_e( 'Contact information', 'ggaia' ); ?></h2><p><?php esc_html_e( 'Use the details of the person responsible for this application.', 'ggaia' ); ?></p>
<div class="fields">
<label><?php esc_html_e( 'First name', 'ggaia' ); ?><input name="first" required autocomplete="given-name"></label>
<label><?php esc_html_e( 'Last name', 'ggaia' ); ?><input name="last" required autocomplete="family-name"></label>
<label><?php esc_html_e( 'Job title', 'ggaia' ); ?><input name="title" required autocomplete="organization-title"></label>
<label><?php esc_html_e( 'Department (optional)', 'ggaia' ); ?><input name="department"></label>
<label><?php esc_html_e( 'Official email address', 'ggaia' ); ?><input name="email" required type="email" autocomplete="email"></label>
<label><?php esc_html_e( 'Phone number with country code', 'ggaia' ); ?><input name="phone" required type="tel" autocomplete="tel" placeholder="+971 50 123 4567"></label>
<label><?php esc_html_e( 'Alternative email (optional)', 'ggaia' ); ?><input name="alternate" type="email"></label>
<label><?php esc_html_e( 'How did you hear about us? (optional)', 'ggaia' ); ?><select name="channel"><option value=""><?php esc_html_e( 'Select source', 'ggaia' ); ?></option><option><?php esc_html_e( 'Search engine', 'ggaia' ); ?></option><option><?php esc_html_e( 'LinkedIn', 'ggaia' ); ?></option><option><?php esc_html_e( 'Email', 'ggaia' ); ?></option><option><?php esc_html_e( 'Colleague or referral', 'ggaia' ); ?></option><option><?php esc_html_e( 'Previous participation', 'ggaia' ); ?></option><option><?php esc_html_e( 'Event', 'ggaia' ); ?></option><option><?php esc_html_e( 'Other', 'ggaia' ); ?></option></select></label>
</div></section>
<section hidden>
<h2><?php esc_html_e( 'Award entry', 'ggaia' ); ?></h2><p><?php esc_html_e( 'Choose one category for this project. Enter all responses in English.', 'ggaia' ); ?></p>
<div class="fields">
<label><?php esc_html_e( 'Entry route', 'ggaia' ); ?><select name="route" required><option value=""><?php esc_html_e( 'Select route', 'ggaia' ); ?></option><option><?php esc_html_e( 'Solution providers', 'ggaia' ); ?></option><option><?php esc_html_e( 'Implementers', 'ggaia' ); ?></option></select></label>
<label><?php esc_html_e( 'Award category', 'ggaia' ); ?><select name="category" required></select></label>
<label class="wide"><?php esc_html_e( 'Project / solution name', 'ggaia' ); ?><input name="project" required></label>
<label class="wide"><?php esc_html_e( 'Project summary', 'ggaia' ); ?><textarea name="summary" required rows="5" data-limit="100"></textarea><output></output><small><?php esc_html_e( 'For publication if selected. Exclude confidential information. This summary is separate from your five answers.', 'ggaia' ); ?></small></label>
</div></section>
<section hidden>
<h2><?php esc_html_e( 'Assessment & evidence', 'ggaia' ); ?></h2><p><?php esc_html_e( 'Write in English. Include a source for each major claim. Mark confidential evidence clearly.', 'ggaia' ); ?></p>
<div id="total"></div>
<div class="prompt"><div><span class="kicker"><?php esc_html_e( '01 · 35 POINTS', 'ggaia' ); ?></span><h3><?php esc_html_e( 'Measurable impact', 'ggaia' ); ?></h3><p><?php esc_html_e( 'What changed, for whom and by how much? Give the baseline, result, period, sample size and source.', 'ggaia' ); ?></p></div><label><?php esc_html_e( 'Measurable impact', 'ggaia' ); ?><textarea required rows="5" name="answer0" data-limit="200"></textarea><output></output></label></div><div class="prompt"><div><span class="kicker"><?php esc_html_e( '02 · 20 POINTS', 'ggaia' ); ?></span><h3><?php esc_html_e( 'Innovation', 'ggaia' ); ?></h3><p><?php esc_html_e( 'What did generative AI make possible? Compare your approach with the best practical alternative.', 'ggaia' ); ?></p></div><label><?php esc_html_e( 'Innovation', 'ggaia' ); ?><textarea required rows="5" name="answer1" data-limit="150"></textarea><output></output></label></div><div class="prompt"><div><span class="kicker"><?php esc_html_e( '03 · 15 POINTS', 'ggaia' ); ?></span><h3><?php esc_html_e( 'Quality &amp; reliability', 'ggaia' ); ?></h3><p><?php esc_html_e( 'How did you test performance, identify errors and handle failures under real conditions?', 'ggaia' ); ?></p></div><label><?php esc_html_e( 'Quality &amp; reliability', 'ggaia' ); ?><textarea required rows="5" name="answer2" data-limit="150"></textarea><output></output></label></div><div class="prompt"><div><span class="kicker"><?php esc_html_e( '04 · 20 POINTS', 'ggaia' ); ?></span><h3><?php esc_html_e( 'Responsible AI', 'ggaia' ); ?></h3><p><?php esc_html_e( 'What risks did you find? Explain how you protect data, check for bias and involve people in important decisions.', 'ggaia' ); ?></p></div><label><?php esc_html_e( 'Responsible AI', 'ggaia' ); ?><textarea required rows="5" name="answer3" data-limit="150"></textarea><output></output></label></div><div class="prompt"><div><span class="kicker"><?php esc_html_e( '05 · 10 POINTS', 'ggaia' ); ?></span><h3><?php esc_html_e( 'Scalability &amp; sustainability', 'ggaia' ); ?></h3><p><?php esc_html_e( 'What will it cost to maintain or expand the project? Describe the resources and support you need.', 'ggaia' ); ?></p></div><label><?php esc_html_e( 'Scalability &amp; sustainability', 'ggaia' ); ?><textarea required rows="5" name="answer4" data-limit="100"></textarea><output></output></label></div>
<h3><?php esc_html_e( 'Supporting evidence', 'ggaia' ); ?></h3>
<p><?php esc_html_e( 'Attach one PDF (maximum 30 MB). You may include external links in the PDF if needed. Files stay in this tab only.', 'ggaia' ); ?></p>
<div class="fields"><label><?php esc_html_e( 'Evidence PDF', 'ggaia' ); ?><input type="file" id="pdf" required accept="application/pdf,.pdf"></label><label><?php esc_html_e( 'Video URL (optional)', 'ggaia' ); ?><input name="video" type="url" placeholder="https://"></label></div>
</section>
<section hidden>
<h2><?php esc_html_e( 'Review & payment', 'ggaia' ); ?></h2>
<p><?php esc_html_e( 'Check all projects and your contact details. Select Edit to make changes.', 'ggaia' ); ?></p>
<div id="review"></div>
<div class="bill"><h3><?php esc_html_e( 'Estimated entry fees · USD', 'ggaia' ); ?></h3>
<?php
$ggaia_open  = strtotime( (string) ggaia_cycle( 'entries_open' ) );
$ggaia_early = strtotime( (string) ggaia_cycle( 'early_deadline' ) );
$ggaia_final = strtotime( (string) ggaia_cycle( 'final_deadline' ) );
$ggaia_year  = gmdate( 'Y', $ggaia_final ? $ggaia_final : time() );
$ggaia_early_label = sprintf( 'Early · %s to %s %s', gmdate( 'j F', $ggaia_open ? $ggaia_open : time() ), gmdate( 'j F', $ggaia_early ? $ggaia_early : time() ), $ggaia_year );
$ggaia_standard_label = sprintf( 'Standard · %s to %s %s', gmdate( 'j F', $ggaia_early ? $ggaia_early + DAY_IN_SECONDS : time() ), gmdate( 'j F', $ggaia_final ? $ggaia_final : time() ), $ggaia_year );
?>
<?php $ggaia_is_early = ggaia_entry_is_early(); ?>
<label><?php esc_html_e( 'Entry period', 'ggaia' ); ?><select id="period" data-fixed="1"><option value="<?php echo esc_attr( $ggaia_is_early ? 'early' : 'standard' ); ?>" selected><?php echo esc_html( $ggaia_is_early ? $ggaia_early_label : $ggaia_standard_label ); ?></option></select></label>
<div id="feesCalc" aria-live="polite"></div>
<p><?php esc_html_e( 'Payment is online only. Fees are non-refundable once paid. Both deadlines fall at 23:59 GMT. The payment date determines the applicable rate.', 'ggaia' ); ?></p></div>
<!-- No name: entry.js persists every named control, then resetConsent() unchecks these on any edit. -->
<label class="agree"><input type="checkbox" id="truth" required><?php esc_html_e( 'I confirm the information is accurate and I have permission to submit the materials.', 'ggaia' ); ?></label>
<label class="agree"><input type="checkbox" id="terms" required><?php esc_html_e( 'I agree to the', 'ggaia' ); ?> <a href="/terms-and-conditions/" target="_blank"><?php esc_html_e( 'terms and conditions', 'ggaia' ); ?></a> <?php esc_html_e( 'and have read the', 'ggaia' ); ?> <a href="/privacy-policy/" target="_blank"><?php esc_html_e( 'privacy policy', 'ggaia' ); ?></a>.</label>
<?php if ( ggaia_entry_newsletter_available() ) : ?>
<!-- No name: kept out of the draft. entry.js ticks it by default and leaves the applicant's choice alone on edits. -->
<label class="agree"><input type="checkbox" id="newsletter"><?php echo esc_html( ggaia_entry_newsletter_consent_text() ); ?></label>
<?php endif; ?>
<p id="ready" role="status"></p>
<div id="ggaia-confirm" hidden role="dialog" aria-modal="true" aria-labelledby="ggaia-confirm-title">
<h3 id="ggaia-confirm-title"><?php esc_html_e( 'Confirm your application', 'ggaia' ); ?></h3>
<p><?php esc_html_e( 'Check these details and the fee. You can go back and edit before this is sent.', 'ggaia' ); ?></p>
<dl id="ggaia-confirm-summary"></dl>
<p id="ggaia-confirm-fee"></p>
<div id="ggaia-confirm-actions">
<button type="button" id="ggaia-confirm-back"><?php esc_html_e( 'Back to edit', 'ggaia' ); ?></button>
<button type="button" class="primary" id="ggaia-confirm-go"><?php esc_html_e( 'Confirm and submit →', 'ggaia' ); ?></button>
</div>
</div>
<?php $ggaia_window = ggaia_entry_window(); ?>
<?php if ( ! $ggaia_window['is_open'] ) : ?>
<p class="entry-closed" role="status"><?php echo esc_html( 'after' === $ggaia_window['state'] ? sprintf( /* translators: %s: date. */ __( 'Entries are closed. The %s entry period ended on %s.', 'ggaia' ), (string) ggaia_cycle( 'cycle_year' ), date_i18n( 'j F Y', (int) $ggaia_window['close'] ) ) : sprintf( /* translators: %s: date. */ __( 'Entries are closed. The form opens on %s.', 'ggaia' ), date_i18n( 'j F Y', (int) $ggaia_window['open'] ) ) ); ?></p>
<button type="button" class="primary" id="ggaia-submit" disabled><?php esc_html_e( 'Submit entry →', 'ggaia' ); ?></button>
<?php elseif ( ggaia_entry_payment_available() ) : ?>
<button type="button" class="primary" id="ggaia-pay"><?php esc_html_e( 'Pay entry fee →', 'ggaia' ); ?></button>
<?php else : ?>
<button type="button" class="primary" id="ggaia-submit"><?php esc_html_e( 'Submit entry →', 'ggaia' ); ?></button>
<?php endif; ?>
<div aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden">
<label><?php esc_html_e( 'Leave this field empty', 'ggaia' ); ?><input type="text" name="ggaia_hp" id="ggaia_hp" value="" tabindex="-1" autocomplete="off"></label>
</div>
<div id="ggaia-pay-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="ggaia-pay-title">
<div id="ggaia-pay-sheet" tabindex="-1">
<h3 id="ggaia-pay-title"><?php esc_html_e( 'Pay your entry fee', 'ggaia' ); ?></h3>
<p id="ggaia-pay-copy"></p>
<p id="ggaia-pay-error" role="alert"></p>
<div id="ggaia-pay-panel"></div>
<div id="ggaia-pay-actions">
<button type="button" id="ggaia-pay-close"><?php esc_html_e( 'Close', 'ggaia' ); ?></button>
</div>
</div>
</div>
</section>
</form>
<p id="error" role="alert"></p>
<div class="controls"><button id="back"><?php esc_html_e( '← Back', 'ggaia' ); ?></button><button id="download"><?php esc_html_e( 'Download application', 'ggaia' ); ?></button><button id="next" class="primary"><?php esc_html_e( 'Continue →', 'ggaia' ); ?></button></div>
<p class="footnote"><?php esc_html_e( 'Download a readable copy for review or use Save & continue later to export an editable draft. Both include contact details. Keep the files private.', 'ggaia' ); ?> <a href="<?php echo esc_url( GGAIA_URI . '/assets/worksheet.txt' ); ?>" download><?php esc_html_e( 'Blank worksheet', 'ggaia' ); ?></a></p>
</div>

	<?php
endwhile;

get_footer();
