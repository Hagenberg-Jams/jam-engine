import { handleRequest, handleStatus } from '../_repos-logic.js';
import config from '../_repos-config.json';

export const onRequestGet = ({ request, env }) => handleStatus(request, env, { now: Date.now() }, config);
export const onRequestPost = ({ request, env }) => handleRequest(request, env, { fetch: (...args) => fetch(...args), now: Date.now() }, config);
