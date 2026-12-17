<ol class="eb-account-steps" aria-label="Create your workspace">
    @php($accountSteps = ['account' => 'Account', 'business' => 'Business'])
    @foreach((($storeStart ?? false) ? $accountSteps : ['template' => 'Template'] + $accountSteps) as $stepKey => $stepLabel)
        <li @if($currentStep === $stepKey) aria-current="step" @endif>
            <span aria-hidden="true">{{ $loop->iteration }}</span>{{ $stepLabel }}
        </li>
    @endforeach
</ol>
