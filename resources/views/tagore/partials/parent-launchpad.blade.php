<section class="parent-launchpad" aria-label="Parent quick actions">
  <div class="parent-launchpad-group"><h2>Academics &amp; learning</h2><div class="parent-launchpad-grid">
    <a class="parent-launchpad-item" href="{{ route('tagore.diary.index') }}"><span class="parent-launchpad-icon" aria-hidden="true">📘</span><span class="parent-launchpad-copy"><strong>Daily diary</strong><small>Class notes and updates</small></span></a>
    <a class="parent-launchpad-item" href="{{ route('tagore.homework.index') }}"><span class="parent-launchpad-icon" aria-hidden="true">✏️</span><span class="parent-launchpad-copy"><strong>Homework</strong><small>Assignments and submissions</small></span></a>
    <a class="parent-launchpad-item" href="{{ route('tagore.examinations.admit-cards.available') }}"><span class="parent-launchpad-icon" aria-hidden="true">🎓</span><span class="parent-launchpad-copy"><strong>Exams &amp; admit cards</strong><small>Upcoming examination access</small></span></a>
    <a class="parent-launchpad-item" href="{{ route('tagore.meetings.index') }}"><span class="parent-launchpad-icon" aria-hidden="true">🗓️</span><span class="parent-launchpad-copy"><strong>Parent–teacher meetings</strong><small>Book and manage meetings</small></span></a>
    <a class="parent-launchpad-item" href="{{ route('tagore.library.index') }}"><span class="parent-launchpad-icon" aria-hidden="true">📚</span><span class="parent-launchpad-copy"><strong>Library</strong><small>Books and circulation</small></span></a>
    <a class="parent-launchpad-item" href="{{ route('tagore.knowledge.index') }}"><span class="parent-launchpad-icon" aria-hidden="true">💡</span><span class="parent-launchpad-copy"><strong>Knowledge assistant</strong><small>School guidance and answers</small></span></a>
  </div></div>
  <div class="parent-launchpad-group"><h2>Communication &amp; support</h2><div class="parent-launchpad-grid">
    <a class="parent-launchpad-item" href="{{ route('tagore.inbox.index') }}"><span class="parent-launchpad-icon" aria-hidden="true">✉️</span><span class="parent-launchpad-copy"><strong>Messages</strong><small>Notifications and replies</small></span></a>
    <a class="parent-launchpad-item" href="{{ route('tagore.communication.preferences') }}"><span class="parent-launchpad-icon" aria-hidden="true">🔔</span><span class="parent-launchpad-copy"><strong>Communication settings</strong><small>Manage contact preferences</small></span></a>
    <a class="parent-launchpad-item" href="{{ route('tagore.support.index') }}"><span class="parent-launchpad-icon" aria-hidden="true">🛟</span><span class="parent-launchpad-copy"><strong>Help &amp; support</strong><small>Raise and track a request</small></span></a>
    <a class="parent-launchpad-item" href="{{ route('tagore.attendance.corrections.index') }}"><span class="parent-launchpad-icon" aria-hidden="true">📅</span><span class="parent-launchpad-copy"><strong>Attendance correction</strong><small>Request a record review</small></span></a>
  </div></div>
  <div class="parent-launchpad-group"><h2>Family services</h2><div class="parent-launchpad-grid">
    <a class="parent-launchpad-item" href="#family-fees-heading"><span class="parent-launchpad-icon" aria-hidden="true">₹</span><span class="parent-launchpad-copy"><strong>Family fee payments</strong><small>One checkout for siblings</small></span></a>
    <a class="parent-launchpad-item" href="{{ route('tagore.fees.wallet') }}"><span class="parent-launchpad-icon" aria-hidden="true">💳</span><span class="parent-launchpad-copy"><strong>Fee wallet</strong><small>View wallet balance and activity</small></span></a>
    <a class="parent-launchpad-item" href="#children-heading"><span class="parent-launchpad-icon" aria-hidden="true">👨‍👩‍👧</span><span class="parent-launchpad-copy"><strong>Your children</strong><small>Open profiles, fees and results</small></span></a>
    @if($hostelResidents->isNotEmpty())<a class="parent-launchpad-item" href="#hostel-family-heading"><span class="parent-launchpad-icon" aria-hidden="true">🏠</span><span class="parent-launchpad-copy"><strong>Hostel updates</strong><small>Roll call and outpass status</small></span></a>@endif
    @if($cards->isNotEmpty())<a class="parent-launchpad-item" href="{{ route('tagore.parent.olympiad.index',$cards->first()->student_id) }}"><span class="parent-launchpad-icon" aria-hidden="true">🏅</span><span class="parent-launchpad-copy"><strong>Olympiad &amp; competitions</strong><small>Student registrations and results</small></span></a>@endif
  </div></div>
</section>
