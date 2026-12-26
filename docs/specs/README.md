# /docs/spec index

Small, trustworthy source files for the TFN Academy backend. Give the agent ONLY the files listed for the current phase.

| Phase | Give the agent these files |
|---|---|
| 0 Foundation | none (AGENTS.md only) + `rules.md` section 1 |
| 1 Programmes, cohorts, media | `programmes.json`, `lookups.json` (faqs), `rules.md` sections 5, 14 |
| 2 Applications, scholarships | `scholarships.json`, `lookups.json`, `rules.md` sections 1, 2, 3 |
| 3 Payments, promo codes | `settings-and-promos.json`, `rules.md` sections 4, 5 |
| 4 Engagement forms | `kids-and-corporate.json`, `lookups.json`, `rules.md` sections 6, 7, 8, 9, 10 |
| 5 Talent, certificates, blog, careers | `talent.json`, `certificates.json`, `blog.json`, `careers.json`, `testimonials.json`, `rules.md` sections 7, 8, 12, 13 |
| 6 TFN Hub | `hub.json`, `rules.md` section 11 |
| 7 Settings, dashboards, hardening | `settings-and-promos.json` |

Notes
- All money is in kobo (NGN x 100).
- Files marked sample or placeholder are seed data only; real data is loaded via admin.
- Fields named `icon` are frontend Lucide icon keys, store as strings.
