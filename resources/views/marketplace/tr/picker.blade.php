<div class="market-picker">
<label>Search markets<input type="search" placeholder="Market, city or date" data-find-market autocomplete="off"></label>
<label>{{ $field==='market_id'?'Tag a market in this video':(($isTr ?? false)?'Market':'Market date') }}
<select name="{{ $field }}" data-choose-market>
<option value="">{{ $field==='market_id'?'No market tag':(($isTr ?? false)?'Travelers Rest · All dates':'All dates') }}</option>
@foreach($markets as $event)
<option value="{{ $event->id }}" @selected((string)$chosen===(string)$event->id)>{{ $event->source?->venue_slug==='travelers-rest-farmers-market'?'Travelers Rest · ':'' }}{{ $event->name }} · {{ $event->starts_at->timezone($event->timezone)->format('M j, Y') }} · {{ $event->address }}</option>
@endforeach
</select></label>
<small role="status"></small>
</div>
<script>
(()=>{
const box=document.currentScript.previousElementSibling, search=box.querySelector('input'), pick=box.querySelector('select'), choices=[...pick.options].slice(1)
search.addEventListener('input',()=>{
const term=search.value.trim().toLowerCase()
let n=0
for(const option of choices){
 const matches=option.text.toLowerCase().includes(term)
 option.hidden=!matches && !option.selected
 option.disabled=option.hidden
 if(matches)n++
}
box.querySelector('small').textContent=term?n+(n===1?' matching date.':' matching dates.'):''
})
})()
</script>
