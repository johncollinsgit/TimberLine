# Maker storefront referrals in Shop

The editorial catalog links purchases and order requests to the public stores of makers whose Markets & Makers profiles are approved. The reviewed data is in `config/marketplace_editorial_shop.php`. `EditorialShopCatalog::items()` removes entries when their maker is no longer approved or a URL points outside that maker’s reviewed domain. Each row has an exact product URL, a source page, the maker-owned product image URL, a price in USD cents, the date checked and the type of handoff.

On December 7, 2026 the public directory listed both participating makers. [Modern Forestry profile](https://marketsandmakers.com/makers/modern-forestry-nmeiji) · [Carolina Barrel Co. profile](https://marketsandmakers.com/makers/carolina-barrel-co-hrcgig)

**Modern Forestry.** The twelve entries come from the retail storefront’s published product pages. Each link selects the exact variant used for its image and price. At review every selected option was available on its public page and each image returned an image successfully. Some accessories are offered by the store alongside its candles. The linked shop confirms current stock, shipping, price and returns. This editorial selection uses public product pages only. [Modern Forestry retail shop](https://theforestrystudio.com/)

**Carolina Barrel Co.** The Lift Barrel page lists a $2,199 starting price, a maker-supplied studio image and a build-to-order freight review. The seller confirms tax, delivery and final price before payment. Its handoff uses `purchase_mode=quote`. [Lift Barrel specifications and order request](https://carolinabarrelcompany.com/products/lift-barrel)

Recheck the product, selected option, current public price and corresponding photo before changing a card. Remove a retired product. The links carry a public variant identifier when applicable. The catalog does not enroll any merchant channel, send referral codes, place orders, claim attribution, post rewards or move inventory.
