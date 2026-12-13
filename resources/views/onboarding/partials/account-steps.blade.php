<ol class="eb-account-steps" aria-label="Create your workspace">
    @foreach(['template' => 'Business type', 'account' => 'Account', 'business' => 'Details'] as $stepKey => $stepLabel)
        <li @if($currentStep === $stepKey) aria-current="step" @endif>
            <span aria-hidden="true">{{ $loop->iteration }}</span>{{ $stepLabel }}
        </li>
    @endforeach
</ol>
