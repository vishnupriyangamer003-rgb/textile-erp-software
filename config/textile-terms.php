<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

/*
 |--------------------------------------------------------------------------
 | Textile glossary (Phase 33.3)
 |--------------------------------------------------------------------------
 |
 | Single source of truth for the plain-English meanings shown by the
 | <x-help-tip> component. A tip may pass `meaning="..."` explicitly; when it
 | does not, help-tip looks the term up here by slug, so wording stays
 | consistent everywhere a textile term first appears.
 |
 | Keys are the slug of the displayed term: "On hand" -> "on-hand".
 |
 */

return [
    'on-hand' => 'Stock physically sitting at a godown or location — what the mill actually owns right now.',
    'reserved' => 'Quantity promised to a sales order but not yet issued, so it cannot be promised twice.',
    'available' => 'On hand minus reserved — the number you can safely promise or issue.',
    'reservation' => 'A promise that shrinks Available without moving a single unit of stock; release it and the promise goes back.',
    'qa-hold' => 'Quantity kept aside after a receipt until Quality decides: release it, rework it or reject it.',
    'correction' => 'A hand-count fix with a mandatory reason — it writes a new stock row instead of editing history.',
    'grn' => 'Goods Receipt Note — the document recording what arrived, what was accepted and what went to quality hold.',
    'wastage' => 'Material used up beyond the plan; it is subtracted so issued = returned + wastage + consumed.',
    'offcut' => 'The usable remainder left after cutting, registered as its own package with its own journal.',
    'roll' => 'A variable-length package whose actual length is measured when handled, not declared up front.',
    'wip' => 'Work in Progress — cloth that has started on the floor and is not finished goods yet.',
    'rework' => 'A lot sent back for another pass; it lives in its own bucket and never counts as good WIP.',
    'scrap' => 'A lot written off for good — it needs a reason and can never move forward again.',
    'allocation' => 'Stock set aside for one sales order line so no other order can take it.',
    'bom-explosion' => 'Breaking a bill of materials into every raw material, quantity and unit the order will need.',
    'effective-window' => 'The dates a formula version is valid from; outside them the previous approved version still applies.',
    'conversion' => 'A two-way factor between compatible units — kg ↔ g yes, kg ↔ m never.',
    'stage' => 'One step of the manufacturing route, such as weaving or dyeing, copied onto each order at creation.',
    'traceability' => 'The yarn-to-buyer chain: every package, order and dispatch linked stage by stage.',
    'short-close' => 'Closing the remaining pending quantities on a partially received order without cancelling what already arrived.',
];
