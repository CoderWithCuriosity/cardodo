<?php
/*
 * Deployment settings. Only needed when the frontend is on a different domain.
 * If the whole project sits on one domain (e.g. yoursite.com/Pindodo/), leave both as they are.
 */

// Public URL of this backend folder, no trailing slash. Leave '' to detect it from the request.
// Example for a split setup: 'https://api.yourdomain.com'
const PUBLIC_BASE_URL = '';

// Origins allowed to call this API from another domain (your Vercel frontend), no trailing slash.
// Same-domain setups do not need this. Add http://localhost:3000 here while developing locally.
const ALLOWED_ORIGINS = [
    'https://your-site.vercel.app',
];
