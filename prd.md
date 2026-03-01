# Product Requirements Document: Nano-Renos

Source: consolidated from agents.md

## 1. Executive Summary

### Product Overview
Nano-Renos is a WordPress plugin that enables homeowners and pros to visualise targeted renovation concepts inside their actual spaces. Upload a room photo, describe the desired makeover, add material inspirations, and Nano-Renos delivers a Gemini-powered, photorealistic render that respects the room’s architecture and only updates the surfaces you specify.

### Key Value Proposition
- **Instant Visualization**: Preview cabinetry, flooring, finishes, and layout tweaks in seconds.
- **Risk-Free Decisions**: Iterate rapidly before committing budget or contractors.
- **Time & Cost Savings**: Reduce physical sampling, trips, and back-and-forth revisions.
- **Professional Results**: AI maintains perspective, lighting, and untouched elements for believable concepts.

## 2. Product Goals & Objectives

### Primary Goals
1. Deliver an intuitive renovation concept workflow directly inside WordPress.
2. Increase customer confidence in renovation decisions and vendor selection.
3. Reduce costly rework by aligning on visuals before construction begins.
4. Generate qualified leads for renovation partners (contractors, showrooms, suppliers).

### Success Metrics
- Average session duration > 5 minutes.
- > 15% of users request a renovation quote or consultation.
- NPS > 40.
- Image generation time < 10 seconds.
- 10,000+ monthly active users within 6 months.

## 3. User Personas

### Homeowner Hannah
- Age: 35-55
- Tech savvy: moderate
- Goals: Renovate confidently and stay on budget
- Pain points: Hard to visualise remodel outcomes, nervous about costly mistakes

### Professional Pete
- Age: 30-50
- Role: Interior designer or contractor
- Goals: Deliver quick client presentations
- Pain points: Sample logistics, client indecision, last-minute scope changes

## 4. Functional Requirements

### 4.1 Core Features
- **Image Upload & Validation**: JPEG/PNG/WEBP (max 10MB), minimum 800x600px, with optional multi-image inspiration gallery and iteration controls.
- **Renovation Presets**: WordPress custom post type capturing scope (surfaces allowed to change), descriptive brief, featured imagery, and material cues.
- **Material Library**: Admin-managed list of materials including dimensions, style descriptors, and a taxonomy of material types (e.g., flooring, counters, siding).
- **AI Processing**: Server-side integration with Google's Gemini 2.5 Flash Image model for constraint-aware edits that preserve lighting and structure.
- **Results, Iteration & Sharing**: Before/after slider, download/share actions, reuse generated output as a new base image, and optional WordPress media persistence.

### 4.2 User Flow
1. Landing Page -> Clear value proposition with CTA
2. Upload Room Photo -> Drag & drop or browse interface
3. Define Renovation Focus -> Choose target surfaces or preset scope
4. Browse Renovation Presets -> Filter and search catalog
5. Generate Visualization -> Loading state with spinner overlay
6. View Results -> Interactive before/after comparison
7. Take Action -> Save, share, or request quotes/consultations

### 4.3 WordPress Admin Experience
- Dedicated Nano-Renos menu with Dashboard, Renovation Presets, Material Library, and Settings.
- Presets CPT with featured image, scope fields, descriptive brief, and optional pricing metadata.
- Materials CPT storing dimensions, style descriptors, and taxonomy-based material types.
- Settings page for Gemini credentials, preferred models, rate limiting, and debug logging.
- Capability-aware access: `manage_options` for settings, `edit_posts` for CPTs.

## 5. Technical Specifications

### 5.1 Technology Stack
- **Platform**: WordPress 6.6+ (PHP 8.1+)
- **Backend**: WordPress Settings API, REST API, Transients API, Media Library
- **Frontend**: Vanilla ES6, shortcode + Gutenberg block wrapper
- **Styling**: Tailwind-inspired utility CSS delivered as a static stylesheet
- **External Services**: Google Gemini 2.5 Flash Image API

### 5.2 Hosting & Infrastructure
- Any WordPress-compatible host (WP Engine, Kinsta, SiteGround, etc.)
- Assets served through WordPress with optional CDN already in place
- Media uploads stored in the WordPress media library
- Caching: WordPress object cache/transients for rate limiting plus page caching/CDN for front-end pages

### 5.3 API Architecture
Namespace `nano-renos/v1`
```
GET  /nano-renos/v1/presets   - Retrieve published renovation presets, materials, and material types
POST /nano-renos/v1/process   - Upload room image, optional inspirationImages[], submit sample + iteration payloads, trigger Gemini processing
```
Authentication via `X-WP-Nonce` (`wp_rest`) with per-minute rate limiting and capability checks.

## 6. Design Specifications
- Brand colors: #171a56 primary, #ff4a4a secondary, white background.
- Typography: Inter (bold headings, light body).
- Components: Buttons, cards, forms, loading overlay with animated spinner.
- Responsive breakpoints: 320-768 (mobile), 768-1024 (tablet), 1024+ (desktop).

## 7. User Experience Considerations
- WCAG 2.1 AA compliance (contrast, keyboard navigation, aria labels).
- Clear error handling for uploads, processing, and rate limiting.
- Optional onboarding copy within the Dashboard.

## 8. Security & Privacy
- Nonce validation and capability checks across admin and REST endpoints.
- File validation (size, mime type, dimensions) before processing.
- TLS/HTTPS assumed for all data in transit.

## 9. Monetization Strategy
- Lead generation for renovation partners (contractors, designers, suppliers).
- Premium tiers (no watermark, higher resolution, unlimited iterations).
- Affiliate partnerships and potential white-label licensing.

## 10. Launch / Future Work
- MVP: Upload -> Generate -> Share flow with presets and custom materials.
- Phase 2: Analytics hooks, optional queueing, deeper material metadata.
- Future: AR/VR preview, AI style recommendations, pricing calculators.
