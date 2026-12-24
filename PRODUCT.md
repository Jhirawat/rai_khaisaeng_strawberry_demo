# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

1. **Retail customers:** order a few boxes on a phone, usually once a season. They will not make an account just to buy fruit.
2. **Wholesale buyers:** shops and processors who need tens of kilograms up to tonnes, by grade and harvest date.
3. **The farm (family):** decides how each harvest is split, checks payment slips, packs and ships. Mostly on a phone.

## Product Purpose

A family strawberry farm in Samoeng, Chiang Mai. The system takes orders for fresh fruit by harvest date and for processed goods from stock, so nothing is promised twice. **It is not in real use yet.**

## Operating Context

- Output is counted in tonnes. The base unit everywhere is the kilogram.
- Fresh fruit is sold by harvest round and paid by transfer first. Processed goods come from stock and may be cash on delivery.
- Customers choose where to ship. Fresh fruit going far must travel cold.
- There is no bank API. A QR code can carry the amount, but a person still checks the slip.

## Capabilities and Constraints

- Laravel 12, Blade, Bootstrap 5, MySQL. No rewrite, no new front-end framework.
- The order, payment and stock workflow in `app/Services/OrderWorkflowService.php` is tested. Extend it, do not go around it.
- Payment details live in settings, never in the repository.

## Brand Commitments

- Name: ไร่ไขแสงสตรอว์เบอร์รี / Rai Khaisaeng Strawberry. Real name and logo may be shown; customers, orders and slips in demos are made up.
- Cream, strawberry red and leaf green, in the shop and in the back office alike. Thai first, with English.

## Evidence on Hand

None from real use. Never invent sales figures, reviews or certificates.

## Product Principles

1. Buying takes one page and no account.
2. Never sell fruit that is not there.
3. The farm sees today's work first: slips to check, boxes to pack.
