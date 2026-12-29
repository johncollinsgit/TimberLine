const cents = Number.isSafeInteger;
const monthKey = /^\d{4}-(0[1-9]|1[0-2])$/;

export function runwayMonths(start, count = 12) {
  if (!monthKey.test(start ?? '')) return [];
  const [year, month] = start.split('-').map(Number);
  return Array.from({length:count}, (_,index) => {
    const offset = month - 1 + index;
    return String(year + Math.floor(offset / 12)).padStart(4,'0') + '-' + String(offset % 12 + 1).padStart(2,'0');
  });
}

export function projectRunway({available_cents, monthly_cost_cents, reserveMonths = 1, rows, extra = 0, sales = []}) {
  const reserve = cents(monthly_cost_cents) && monthly_cost_cents >= 0
    ? monthly_cost_cents * reserveMonths : null;
  const result = {months:[], reserve:cents(reserve) ? reserve : null, reserveMonth:null, zeroMonth:null, gapMonth:null,
    openingReserve:false, openingZero:false, gapCents:null, minimum:null, minimumForReserve:null, reviewMonth:null, endCash:null, through:null};
  if (!cents(available_cents) || !cents(extra) || extra < 0 || !rows.length) return result;
  result.openingReserve = cents(result.reserve) && available_cents <= result.reserve;
  result.openingZero = available_cents <= 0;
  const remainingMonths = runwayMonths(rows[0].month,rows.length);
  let cash = available_cents, beforeExtra = available_cents, minimum = 0, minimumForReserve = 0;
  for (const [index,row] of rows.entries()) {
    const month = remainingMonths[index];
    if (!month || row.month !== month || ![row.cost_cents, row.expected_pay_cents, row.other_income_cents, row.planned_support_cents].every(cents)) {
      result.reviewMonth = month || row.month;
      break;
    }
    const net = row.expected_pay_cents + row.other_income_cents - row.cost_cents - row.planned_support_cents;
    beforeExtra += net;
    const sale = sales.filter(entry => entry.month === month && cents(entry.cents) && entry.cents > 0)
      .reduce((total,entry) => total + entry.cents, 0);
    const nextCash = cash + net + extra + sale;
    if (![net,beforeExtra,nextCash].every(cents)) {
      result.reviewMonth = month;
      break;
    }
    cash = nextCash;
    minimum = Math.max(minimum, Math.ceil(-beforeExtra / (index + 1)));
    if (cents(result.reserve)) minimumForReserve = Math.max(minimumForReserve, Math.ceil((result.reserve - beforeExtra) / (index + 1)));
    if (cents(result.reserve) && cash <= result.reserve && !result.reserveMonth) result.reserveMonth = month;
    if (cash <= 0 && !result.zeroMonth) result.zeroMonth = month;
    if (cash < 0 && !result.gapMonth) {
      result.gapMonth = month;
      result.gapCents = -cash;
    }
    result.months.push({...row, balance_cents:cash});
    result.through = month;
  }
  if (result.through) result.endCash = cash;
  if (!result.reviewMonth && result.through) {
    result.minimum = minimum;
    result.minimumForReserve = cents(result.reserve) ? minimumForReserve : null;
  }
  return result;
}

export function projectMetalsBackup(inputs, cash, first, reserve) {
  if (!cash.gapMonth || !cents(first) || first <= 0) return {first:null, reserve:null};
  const sales = [{month:cash.gapMonth, cents:first}];
  const firstSale = projectRunway({...inputs, sales});
  const lastSale = firstSale.gapMonth && cents(reserve) && reserve > 0
    ? projectRunway({...inputs, sales:[...sales, {month:firstSale.gapMonth, cents:reserve}]}) : null;
  return {first:firstSale, reserve:lastSale};
}
