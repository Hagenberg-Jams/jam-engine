import { handleChoose, handleStatus } from '../_rooms-logic.js';
import config from '../_rooms-config.json';

export const onRequestGet = ({ request, env }) => handleStatus(request, env, { now: Date.now() }, config);
export const onRequestPost = ({ request, env }) => handleChoose(request, env, { now: Date.now() }, config);
