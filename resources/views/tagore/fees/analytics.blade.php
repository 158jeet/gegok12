<section class="tg-section tg-fee-analytics" aria-label="Fee analytics overview">
  <div class="tg-section-head">
    <div><span class="tg-eyebrow">Fee intelligence</span><h2>Collection overview</h2><p>Recent collections, payment mix, class-wise balances and upcoming dues across your permitted institutions.</p></div>
    <div class="tg-actions"><span class="tg-status success">{{ $collectionRate }}% collected</span><span class="tg-status">Today ₹{{ number_format($todayCollection,0) }}</span></div>
  </div>
  <div class="tg-two">
    <div class="tg-card tg-fee-analytics-card">
      <div class="tg-section-head"><div><h3>Collection trend</h3><p>Successful receipts · last {{ $analyticsDays }} days</p></div></div>
      @if($paymentTrend->isNotEmpty())
        @php $trendPeak = max(1, (float) $paymentTrend->max('amount')); @endphp
        <div class="tg-chart tg-fee-trend-chart" role="img" aria-label="Daily successful fee collections for the last {{ $analyticsDays }} days">
          @foreach($paymentTrend as $day)
            <div class="tg-bar-wrap"><div class="tg-bar" title="{{ \Carbon\Carbon::parse($day->day)->format('d M') }}: ₹{{ number_format($day->amount,0) }}" style="height:{{ max(5,min(100,($day->amount/$trendPeak)*100)) }}%"></div><span class="tg-bar-label">{{ \Carbon\Carbon::parse($day->day)->format('d M') }}</span></div>
          @endforeach
        </div>
      @else
        <div class="tg-empty"><strong>No successful collections in this period</strong><span>Payments will appear here after they are recorded and posted.</span></div>
      @endif
    </div>
    <div class="tg-card tg-fee-analytics-card">
      <div class="tg-section-head"><div><h3>Payment mode mix</h3><p>Successful collection value by payment mode</p></div></div>
      @if($paymentModes->isNotEmpty())
        @php $modePeak = max(1, (float) $paymentModes->max('amount')); @endphp
        <div class="tg-list">
          @foreach($paymentModes as $mode)
            <div class="tg-list-item tg-fee-mode-row">
              <div class="tg-fee-mode-label"><strong>{{ strtoupper(str_replace('_',' ', $mode->mode ?: 'other')) }}</strong><span>{{ number_format($mode->transactions) }} transactions</span></div>
              <div class="tg-fee-progress"><span style="width:{{ min(100,($mode->amount/$modePeak)*100) }}%"></span></div>
              <strong class="tg-fee-value">₹{{ number_format($mode->amount,0) }}</strong>
            </div>
          @endforeach
        </div>
      @else
        <div class="tg-empty"><strong>No payment modes recorded</strong><span>Mode distribution appears after successful collections.</span></div>
      @endif
    </div>
  </div>
  <div class="tg-two">
    <div class="tg-card tg-fee-analytics-card">
      <div class="tg-section-head"><div><h3>Due vs paid by class</h3><p>Balances grouped by the student's academic year assignment</p></div></div>
      @if($classBalances->isNotEmpty())
        <div class="tg-table-wrap"><table class="tg-table tg-fee-analytics-table">
          <thead><tr><th>Class</th><th>Paid</th><th>Outstanding</th><th>Collection</th></tr></thead>
          <tbody>
          @foreach($classBalances as $class)
            @php $classRate = (float) $class->payable > 0 ? min(100,((float) $class->paid/(float) $class->payable)*100) : 0; @endphp
            <tr><td><strong>{{ $class->class_name ?: 'Not mapped' }}</strong></td><td>₹{{ number_format($class->paid,0) }}</td><td>₹{{ number_format($class->outstanding,0) }}</td><td><div class="tg-fee-progress"><span style="width:{{ $classRate }}%"></span></div><small>{{ number_format($classRate,1) }}%</small></td></tr>
          @endforeach
          </tbody>
        </table></div>
      @else
        <div class="tg-empty"><strong>No class fee balances available</strong><span>Class comparisons appear when fee obligations are linked to academic assignments.</span></div>
      @endif
    </div>
    <div class="tg-card tg-fee-analytics-card">
      <div class="tg-section-head"><div><h3>Fee head exposure</h3><p>Outstanding value by fee component</p></div></div>
      @if($feeHeadBalances->isNotEmpty())
        @php $feeHeadPeak = max(1,(float) $feeHeadBalances->max('outstanding')); @endphp
        <div class="tg-list">
          @foreach($feeHeadBalances as $head)
            <div class="tg-list-item tg-fee-head-row">
              <div><strong>{{ $head->fee_head }}</strong><span>Paid ₹{{ number_format($head->paid,0) }} of ₹{{ number_format($head->payable,0) }}</span></div>
              <div class="tg-fee-progress"><span style="width:{{ min(100,($head->outstanding/$feeHeadPeak)*100) }}%"></span></div>
              <strong class="tg-fee-value">₹{{ number_format($head->outstanding,0) }}</strong>
            </div>
          @endforeach
        </div>
      @else
        <div class="tg-empty"><strong>No fee components available</strong><span>Fee head analytics appears after fee obligations are itemised.</span></div>
      @endif
    </div>
  </div>
  <div class="tg-two">
    <div class="tg-card tg-fee-analytics-card">
      <div class="tg-section-head"><div><h3>Top outstanding balances</h3><p>Students with the largest unpaid balances</p></div></div>
      @if($topDefaulters->isNotEmpty())
        <div class="tg-list">
          @foreach($topDefaulters as $student)
            <a class="tg-list-item tg-fee-drill-row" href="{{ route('tagore.fees.student',['studentId'=>$student->student_id]) }}">
              <div><strong>{{ $student->student_name }}</strong><span>{{ $student->institution }} · Student #{{ $student->student_id }}</span></div>
              <strong class="tg-fee-value">₹{{ number_format($student->outstanding,0) }}</strong>
            </a>
          @endforeach
        </div>
      @else
        <div class="tg-empty"><strong>No outstanding balances</strong><span>Students with pending dues will appear here.</span></div>
      @endif
    </div>
    <div class="tg-card tg-fee-analytics-card">
      <div class="tg-section-head"><div><h3>Upcoming dues</h3><p>Outstanding obligations due in the next 14 days</p></div></div>
      @if($upcomingDues->isNotEmpty())
        <div class="tg-list">
          @foreach($upcomingDues as $due)
            <a class="tg-list-item tg-fee-drill-row" href="{{ route('tagore.fees.student',['studentId'=>$due->student_id]) }}">
              <div><strong>{{ $due->student_name }}</strong><span>{{ $due->institution }} · Due {{ \Carbon\Carbon::parse($due->due_date)->format('d M Y') }}</span></div>
              <strong class="tg-fee-value">₹{{ number_format($due->outstanding_amount,0) }}</strong>
            </a>
          @endforeach
        </div>
      @else
        <div class="tg-empty"><strong>No upcoming dues in the next 14 days</strong><span>New due dates will appear here as fee schedules approach.</span></div>
      @endif
    </div>
  </div>
</section>
