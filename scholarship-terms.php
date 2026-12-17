<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Scholarship Terms, Eligibility and Privacy | Empre Technologies Academy';
$desc = 'How the Empre Technologies Academy scholarship works: who can apply, how applicants are assessed and selected, fair-access adjustments, fees and how your data is used.';
$active = 'training.php';
$mins = (int)sch('minutes'); $cut = (int)sch('cutoff'); $days = (int)sch('link_days'); $mail = support_inbox();
include __DIR__ . '/inc/head.php';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><a href="training.php">Training</a><span>/</span><span class="cur">Scholarship terms</span></div>
<h1>Scholarship terms, eligibility and privacy</h1><p>Plain-language rules so every applicant knows what to expect.</p></div></section>
<section class="section"><div class="container" style="max-width:860px">
<div class="legal">
<h2>1. Who can apply</h2>
<p>Anyone aged 10 or over who wants to learn a technology skill and can show they have a working laptop or computer and a reliable internet connection for live online classes. Applications are open to people in Nigeria and other African countries. Applicants under 18 should have a parent or guardian's knowledge and consent.</p>
<h2>2. How selection works</h2>
<ol><li><b>Apply</b> on the website with true details.</li><li><b>Take the assessment</b>: a short multiple-choice test of basic verbal, quantitative, computer and maths skills, <?= $mins ?> minutes, one attempt. Questions and answer options are shuffled for each applicant.</li><li><b>Score:</b> you see your score immediately. A score is not an offer. Our team reviews scores in batches against a cut-off mark for the course (currently <?= $cut ?>% unless stated otherwise for a course).</li><li><b>Invitation:</b> selected applicants receive a private enrolment link by email, valid for <?= $days ?> days. We can send a new link if it expires.</li><li><b>Waitlist:</b> applicants below the cut-off, or when places are full, are placed on a waitlist and told by email.</li></ol>
<p>Selection is based on assessment results and course capacity. We do not select or reject anyone because of gender, tribe, religion, disability or background.</p>
<h2>3. Fair access and adjustments</h2>
<p>If you have a disability, a health condition or another reason you need extra time or a different set-up, <a href="scholarship-help.php?kind=Accessibility%20or%20extra%20time%20request">tell us before you start</a> and we will look at a reasonable adjustment, such as extra time. If something goes wrong during the test (power cut, server or internet problem), contact support quickly with your application number. We can reopen the assessment where there is a good reason.</p>
<h2>4. Honest participation</h2>
<p>The assessment must be your own work. Before you start you confirm this. The system records the time you take and how many times you leave the test page. These records are only used by our reviewers, who decide whether anything needs follow-up. Giving false information or getting help from others may lead to your application being withdrawn.</p>
<h2>5. Fees</h2>
<p>Tuition for scholarship courses is fully waived. Selected applicants pay a compulsory application fee, stated in their invitation email, and pay it only through their student portal using the bank details shown there. Your portal unlocks after our team confirms the payment. Never pay anyone outside the portal details, and never share your private links.</p>
<h2>6. Your information and privacy</h2>
<p>We collect the details on your application form, your assessment answers and score, and your messages to support. We use them to run the scholarship, to contact you, to assess and select applicants, to provide your training if you are selected, and to improve the programme. We handle personal data in line with the Nigeria Data Protection Act 2023.</p>
<p>Only authorised Empre Technologies staff can see applicant records. We do not sell your information. We share it with a partner only if you are applying through that partner and agree to it. You may ask to see, correct or delete your data at any time by writing to <a href="mailto:<?= e($mail) ?>"><?= e($mail) ?></a>. We keep applicant data only as long as it is needed to run the scholarship and any training that follows, and then delete it or remove what identifies you.</p>
<h2>7. Questions or complaints</h2>
<p>Use the <a href="scholarship-help.php">support form</a> or WhatsApp. If you believe a decision about your application was unfair, tell us in a support request and a senior member of the team who was not involved in the original decision will review it.</p>
<p class="muted small">Empre Technologies Limited reserves the right to update these terms. The version in force when you apply is the one that applies to you.</p>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
