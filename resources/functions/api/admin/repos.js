import { handleAdminAction, handleAdminList } from '../_repos-logic.js';
import config from '../_repos-config.json';

export const onRequestGet = ({ env }) => handleAdminList(env, { now: Date.now() }, config);
export const onRequestPost = ({ request, env }) => handleAdminAction(request, env, { fetch: (...args) => fetch(...args), now: Date.now() }, config);
