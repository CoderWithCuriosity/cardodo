/*
 * Where the API (api.php) lives.
 *
 * Normal setup (everything on one domain): leave API_OVERRIDE empty.
 * The API is found next to this file, so yoursite.com/Pindodo/api.php just works.
 *
 * Split setup (only if the frontend is on another host): set API_OVERRIDE to the
 * backend URL with no trailing slash, e.g. 'https://api.yourdomain.com', and set
 * ALLOWED_ORIGINS in config.php to the frontend URL.
 */
const API_OVERRIDE = '';

window.PD_API = API_OVERRIDE
    || new URL('.', document.currentScript.src).href.replace(/\/$/, '');
