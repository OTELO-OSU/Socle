export const API_URL =
	window.APP_CONFIG?.API_URL || import.meta.env.VITE_API_URL;

export const FRONT_URL =
	window.APP_CONFIG?.FRONT_URL || import.meta.env.VITE_FRONT_URL;

export const FEDE_ACTIVE =
	(window.APP_CONFIG?.FEDE_ACTIVE ?? import.meta.env.VITE_FEDE_ACTIVE) === "true";