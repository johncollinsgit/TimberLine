import assert from 'node:assert/strict';
import test from 'node:test';
import {projectForecast, suggestAllocations, validateForecast} from '../../resources/js/trajectory/cash-forecast-engine.js';

const account = (id, role, opening, allocation, extra = {}) => ({id, role, name: id, opening, allocation, ...extra});
const month = (month, receipts, spending = {}, extra = {}) => ({month, receipts, spending, ...extra});
const input = (accounts, months, options = {}) => ({accounts, months, ...options});
const cash = account('cash', 'income', 0, 0);

test('net new cash fills the income floor and every penny is allocated, including arbitrary account IDs', () => {
    const original = input([account('cash','income',-1,0,{floor: 1}), account('a','other',0,50), account('b','other',0,50)],
        [month('2034-02',3.01,{}, {alreadyReceived:1}), month('2034-03',1.01)]);
    const immutable = structuredClone(original);
    const {months,summary} = projectForecast(original);
    assert.deepEqual(original,immutable);
    assert.equal(months[0].swept,0.01);
    assert.equal(months[0].accounts.a.allocation,0.01);
    assert.equal(months[0].accounts.b.allocation,0);
    assert.equal(months[1].accounts.cash.ending,1);
    assert.equal(months[1].accounts.a.ending,0.52);
    assert.equal(months[1].accounts.b.ending,0.50);
    assert.equal(summary.totalReceipts,3.02);
    assert.equal(summary.endingCash,2.02);
});

test('January distributes prior savings before receipts, honors source floor, and protects Profit', () => {
    const accts = [cash,account('profit','profit',4,20),account('staff','payroll',0,60),account('reserve','savings',10,20,{floor:2})];
    const rows = [month('2033-12',10),month('2034-01',10,{profit:3,staff:12})];
    const a = projectForecast(input(accts,rows,{distribution:{enabled:true,month:1}}));
    const jan=a.months[1].accounts;
    assert.deepEqual([jan.reserve.transferOut,jan.reserve.ending,jan.staff.transferIn,jan.profit.transferIn],[10,4,7.5,2.5]);
    assert.equal(jan.profit.spent,0);
    assert.equal(jan.profit.ending,10.5);
    assert.equal(jan.profit.gap,3);
    assert.equal(jan.staff.ending,7.5);
    assert.equal(a.summary.endingCash,22);
    const frozen = projectForecast(input(accts,rows,{distribution:{enabled:true,month:1,amounts:{'2034-01':0},weights:{staff:100}}}));
    assert.equal(frozen.months[1].accounts.reserve.transferOut,0);
});

test('unpaid bills carry without a negative bank balance or double-counting deficits', () => {
    const result = projectForecast(input([cash,account('rent','opex',0,100,{floor:2})],
        [month('2034-01',5,{rent:10},{cogs:3}),month('2034-02',20,{rent:1})]));
    assert.equal(result.months[0].accounts.rent.required,13);
    assert.equal(result.months[0].accounts.rent.gap,10);
    assert.equal(result.months[0].accounts.rent.ending,2);
    assert.equal(result.months[1].accounts.rent.required,1);
    assert.equal(result.months[1].accounts.rent.spent,11);
    assert.equal(result.months[1].accounts.rent.gap,0);
    assert.equal(result.summary.firstShortfall,'2034-01');
    assert.equal(result.summary.peakGap,10);
    assert.equal(result.summary.totalGap,0);
    assert.equal(result.summary.endingCash,11);
});

test('minimums precede extra, avalanche and snowball target different loans, and payoff caps payments', () => {
    const accts=[cash,account('loans','debt',0,100)];
    const m=[month('2034-02',120)];
    const debts=[{id:'small',balance:40,apr:0,minimum:10},{id:'costly',balance:200,apr:12,minimum:20}];
    const go = strategy => projectForecast(input(accts,m,{debts,strategy,extraDebtPayment:70}));
    const min=go('minimum'),av=go('avalanche'),snow=go('snowball');
    assert.equal(min.summary.totalInterest,2);
    assert.equal(min.summary.totalDebtPaid,30);
    assert.equal(av.months[0].debts[1].extraPaid,70);
    assert.equal(snow.months[0].debts[0].extraPaid,30);
    assert.equal(snow.months[0].debts[0].payoffMonth,'2034-02');
    assert.equal(snow.months[0].debts[1].extraPaid,40);
    assert.equal(snow.summary.endingCash,20);
    assert.equal(snow.summary.endingDebt,142);
    assert.equal(snow.summary.firstShortfall,null);
    const capped=projectForecast(input(accts,[month('2034-02',600),month('2034-03',0)],{debts,strategy:'snowball',extraDebtPayment:500}));
    assert.equal(capped.summary.totalDebtPaid,242);
    assert.equal(capped.summary.endingCash,358);
    assert.equal(capped.months[1].debts[0].minimumDue,0);
});

test('short debt minimums are prorated and later cleared before discretionary principal', () => {
    const p=projectForecast(input([cash,account('d','debt',0,100)],[month('2034-01',5),month('2034-02',45)],{
        debts:[{id:'l',balance:100,apr:0,minimum:10},{id:'h',balance:100,apr:0,minimum:10}],strategy:'avalanche',extraDebtPayment:100}));
    assert.deepEqual(p.months[0].debts.map(d=>d.minimumPaid),[2.5,2.5]);
    assert.equal(p.months[0].totalGap,15);
    assert.equal(p.months[1].accounts.d.required,20);
    assert.equal(p.months[1].accounts.d.gap,0);
    assert.equal(p.summary.totalDebtPaid,50);
});

test('unconfirmed loan terms remain unknown while known minimums still consume cash', () => {
    const p=projectForecast(input([cash,account('d','debt',0,100)],[month('2034-01',50),month('2034-02',50)],
        {debts:[{id:'x',balance:100,apr:null,minimum:20}],strategy:'avalanche',extraDebtPayment:100}));
    assert.equal(p.warnings.length,1);
    assert.equal(p.summary.totalDebtPaid,40);
    assert.equal(p.summary.totalInterest,null);
    assert.equal(p.summary.endingDebt,null);
    assert.equal(p.months[0].debts[0].extraPaid,0);
});

test('an existing cash COGS budget increases the OpEx target, keeps protected targets, and compares the result', () => {
    const a=[cash,account('p','profit',50,10),account('o','opex',0,20),account('w','payroll',0,70)];
    const fixture=input(a,[month('2034-01',100,{o:10,w:45},{cogs:30})]);
    const base=projectForecast(fixture);
    const suggest=suggestAllocations(fixture);
    assert.equal(base.summary.peakGap,20);
    assert.equal(suggest.fixedOpex,10);
    assert.equal(suggest.cogs,30);
    assert.equal(suggest.needs.o,40);
    assert.equal(suggest.allocations.p,10);
    assert.equal(suggest.allocations.o,40);
    assert.equal(suggest.allocations.w,50);
    assert.equal(suggest.peakGap,0);
    const over=suggestAllocations({...fixture,months:[month('2034-01',100,{o:10,w:80},{cogs:50})]});
    assert.equal(over.shortage,50);
    assert.equal(Math.round(Object.values(over.allocations).reduce((s,x)=>s+x,0)*100),10000);
});

test('invalid account totals, cash double counting, missing months, and broken references return validation feedback', () => {
    const a=[cash,account('oper','opex',0,100)];
    for(const fixture of [
        input([cash,account('oper','opex',0,99.99)],[month('2034-01',1)]),
        input(a,[month('2034-01',1,{}, {alreadyReceived:2})]),
        input(a,[month('2034-01',1),month('2034-03',1)]),
        input(a,[month('2034-01',1,{other:3})]),
        input(a,[month('2034-01',1,{}, {cogs:-1})]),
    ]) {
        assert.ok(validateForecast(fixture).length);
        assert.equal(projectForecast(fixture).summary,null);
    }
});

test('each monthly bank ledger reconciles to the penny across transfers, partial deposits and mixed debt payments', () => {
    const groups=[account('bank','income',13.19,0,{floor:17.19}),account('goods','opex',2.27,43.71),
        account('loans','debt',8.04,32.16),account('save','savings',71.12,24.13)];
    const months=Array.from({length:25},(_,i)=>{
        const date=new Date(Date.UTC(2037,10+i,1)).toISOString().slice(0,7);
        return month(date,Math.round((30+((i*7)%11))*101)/100,{goods:19.73},{alreadyReceived:i?0:11.26,cogs:3.62});
    });
    const forecast=projectForecast(input(groups,months,{
        debts:[{id:'note',balance:118,apr:9.25,minimum:5.54}],strategy:'snowball',extraDebtPayment:7.23,
        distribution:{enabled:true,month:1,weights:{loans:65.79,goods:34.21}}}));
    assert.deepEqual(forecast.errors,[]);
    for(const m of forecast.months) {
        const ledgers=Object.values(m.accounts);
        const cents=x=>Math.round(x*100);
        for(const ledger of ledgers) {
            assert.equal(cents(ledger.opening)+cents(ledger.receiptsIn)+cents(ledger.allocation)
                +cents(ledger.transferIn)-cents(ledger.sweepOut)-cents(ledger.transferOut)-cents(ledger.spent),cents(ledger.ending));
        }
        assert.equal(ledgers.reduce((s,l)=>s+cents(l.transferIn)-cents(l.transferOut),0),0);
        assert.equal(ledgers.reduce((s,l)=>s+cents(l.allocation),0),cents(m.swept));
        assert.equal(ledgers.reduce((s,l)=>s+cents(l.ending),0),cents(m.totalCash));
    }
});

test('suggested funding includes the selected extra debt payment and reports seasonality after the suggestion', () => {
    const current=input([cash,account('d','debt',0,15),account('o','opex',0,85)],
        [month('2034-03',100,{o:55})],{debts:[{id:'x',balance:400,apr:0,minimum:10}],strategy:'avalanche',extraDebtPayment:30});
    const suggestion=suggestAllocations(current);
    assert.equal(suggestion.needs.d,40);
    assert.equal(suggestion.allocations.d,40);
    assert.equal(projectForecast(current).months[0].debts[0].extraPaid,5);
    assert.equal(suggestion.peakGap,0);
});

test('sales-based COGS forecasts respond to revenue and deduct paid cash purchases only once', () => {
    const data = input([cash, account('operations','opex',0,100)],
        [month('2034-01',100, {operations:10}, {alreadyReceived:30,cogs:40,cogsPaid:6,bookCogs:50})],
        {cashCogsRate:25.5,bookCogsRate:35});
    const m = projectForecast(data).months[0];
    assert.equal(m.cogs,19.5);
    assert.equal(m.bookCogs,35);
    assert.equal(m.accounts.operations.required,29.5);
    data.months[0].receipts = 80;
    assert.equal(projectForecast(data).months[0].accounts.operations.required,24.4);
    delete data.cashCogsRate;
    assert.equal(projectForecast(data).months[0].cogs,40);
});

test('suggestions keep elected allocation shares while the account can still pay bills', () => {
    const data = input([cash,account('draw','owners',0,20),account('studio','opex',0,80)],
        [month('2034-01',100,{draw:25,studio:75})]);
    const original = suggestAllocations(data);
    assert.equal(original.allocations.draw,20);
    assert.equal(original.shortage,5);
    assert.equal(projectForecast(data).months[0].accounts.draw.spent,20);
    data.accounts[1].lockAllocation=false;
    assert.equal(suggestAllocations(data).allocations.draw,25);
});
