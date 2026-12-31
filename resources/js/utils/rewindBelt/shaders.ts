import { PROJECTION } from '@/utils/rewindScene/shaders';

const AIR = `
	uniform vec4 tint;
	uniform vec3 haze;
	uniform vec2 air;

	vec4 seen(vec3 color, float opacity, float away) {
		return vec4(min(mix(color * tint.rgb, haze, clamp((away - air.x) / (air.y - air.x), 0.0, 1.0) * tint.a), 1.0) * opacity, opacity);
	}
`;

const LAMP = `
	const vec2 LAMP = vec2(-0.7071, 0.7071);
`;

export const THING_VERTEX = `
	precision highp float;

	attribute vec4 fromPlace;
	attribute vec4 tone;
	varying vec4 color;
	${PROJECTION}
	${AIR}
	void main() {
		gl_Position = project(vec4(fromPlace.xyz, 1.0), fromPlace.w);
		color = seen(tone.rgb, tone.a, gl_Position.w);
	}
`;

export const THING_FRAGMENT = `
	precision mediump float;

	varying vec4 color;

	void main() {
		gl_FragColor = color;
	}
`;

export const SHELL_VERTEX = `
	precision highp float;

	const float FRONT_LIGHT = 0.7071;

	attribute vec4 fromPlace;
	attribute vec4 toPlace;
	attribute vec4 tone;
	varying vec4 color;
	${PROJECTION}
	${AIR}
	${LAMP}
	void main() {
		float lit = dot(toPlace.xy, LAMP);

		gl_Position = project(vec4(fromPlace.xyz, 1.0), 0.0);
		color = seen(tone.rgb * min(1.0 + (lit - FRONT_LIGHT) * toPlace.z, 1.06), tone.a * mix(1.0, smoothstep(0.75, 0.98, lit), toPlace.w), gl_Position.w);
		color.a *= fromPlace.w;
	}
`;

export const LIQUID_VERTEX = `
	precision highp float;

	const float SLOSH_FROM = 9.0;
	const float SURFACE = 19.0;

	attribute vec4 fromPlace;
	attribute vec4 toPlace;
	attribute vec4 tone;
	uniform float slosh;
	varying vec3 first;
	varying vec3 second;
	varying vec3 ground;
	varying vec4 inside;
	${PROJECTION}
	void main() {
		vec3 spot = fromPlace.xyz;
		bool lid = toPlace.a > 0.99;

		spot.y += spot.x * slosh * smoothstep(SLOSH_FROM, SURFACE, fromPlace.y);
		gl_Position = project(vec4(spot, 1.0), 0.0);
		first = tone.xyz * 255.0;
		second = toPlace.xyz * 255.0;
		ground = floor(mod(fromPlace.www / vec3(65536.0, 256.0, 1.0), 256.0));
		inside = vec4(fromPlace.xzy, lid ? -1.0 : fromPlace.w / 8.0);
	}
`;

export const LIQUID_FRAGMENT = `
	precision highp float;

	const float SURFACE = 19.0;
	const float RIM = 9.0;
	const float TWIST = 0.55;
	const float FIRST_CORNER = 0.0625;
	const float TRAIL = 0.42;
	const float FIRST_ARM = 0.166;
	const float ARM_HALF = 0.14;

	uniform sampler2D stripes;
	uniform vec2 swirl;
	uniform vec4 scan;
	uniform vec3 beam;
	varying vec3 first;
	varying vec3 second;
	varying vec3 ground;
	varying vec4 inside;

	vec3 gameColor(vec3 shade) {
		vec3 whole = floor(shade + 0.5);
		float hue = whole.x / 64.0 + 0.0078125;
		float saturation = whole.y / 8.0 + 0.0625;
		float lightness = whole.z / 128.0;
		float chroma = (1.0 - abs(2.0 * lightness - 1.0)) * saturation;
		vec3 mixture = clamp(abs(mod(hue * 6.0 + vec3(0.0, 4.0, 2.0), 6.0) - 3.0) - 1.0, 0.0, 1.0) * chroma + lightness - chroma / 2.0;

		return floor(pow(min(floor(mixture * 256.0), 255.0) / 256.0, vec3(0.8)) * 256.0) / 255.0;
	}

	void main() {
		bool lid = inside.w < 0.0;
		float side = lid ? atan(inside.x, inside.y) / 6.2831853 - FIRST_CORNER + (1.0 - length(inside.xy) / RIM) * TWIST : inside.w;
		float striped = texture2D(stripes, vec2(side - swirl.x, inside.z / SURFACE)).r * swirl.y;
		vec3 shade = striped > 0.5 ? second : first;

		if (lid) {
			float arm = fract((side - swirl.x - FIRST_ARM) * 2.0 + 0.25);
			shade = swirl.y > 0.5 && abs(arm - 0.25) < ARM_HALF ? second : swirl.y > 0.5 && abs(arm - 0.75) < ARM_HALF ? first : ground;
		}

		vec3 color = gameColor(shade);
		float off = (inside.z - scan.x) / scan.y;
		float near = off > 0.0 ? exp(-off * TRAIL) : exp(-off * off);

		gl_FragColor = vec4(color * (1.0 + scan.w) + (beam * 0.3 + color * 0.75) * scan.z * near, 1.0);
	}
`;
