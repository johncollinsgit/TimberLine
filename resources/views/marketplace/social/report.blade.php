<details class="community-compose"><summary>Report to the marketplace team</summary>
    <form class="stack" method="post" action="{{ route('marketplace.public.social.report',[$reportKind,$reportId]) }}">@csrf
        <label>Reason<textarea required name="reason" maxlength="320"></textarea></label><button class="button secondary compact">Send report</button>
    </form>
</details>
