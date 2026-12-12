// Inputs are validated dollar amounts. Use integer cents for thresholds and totals.
export function marketBudget({ booth, extra, price, cost, sales, hours }) {
    const cents = amount => Math.round(amount * 100);
    const fixed = cents(booth) + cents(extra);
    const margin = cents(price) - cents(cost);
    const revenue = cents(price) * sales;
    const variable = cents(cost) * sales;
    const net = revenue - variable - fixed;
    return {
        fixed, margin, revenue, variable, net,
        even: margin > 0 ? Math.ceil(fixed / margin) : null,
        hourly: hours > 0 ? Math.sign(net) * Math.round(Math.abs(net) / hours) : null,
    };
}
