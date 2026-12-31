import { PROJECTION } from '@/utils/rewindScene/shaders';

export const MODEL_VERTEX = `
	precision highp float;

	attribute vec4 fromPlace;
	attribute vec4 toPlace;
	attribute vec4 tone;
	uniform float blend;
	uniform vec4 tint;
	uniform vec3 haze;
	uniform vec2 hazeRange;
	uniform vec4 glow;
	uniform vec3 glowTone;
	varying vec4 color;
	varying float brightness;
	${PROJECTION}
	void main() {
		vec4 spot = vec4(mix(fromPlace.xyz, toPlace.xyz, blend), 1.0);
		float lit = max(0.0, 1.0 - distance(spot.xyz, glow.xyz) / glow.w);

		gl_Position = project(spot, fromPlace.w);
		brightness = dot(tone.rgb, vec3(0.3, 0.59, 0.11));
		color = vec4(mix(tone.rgb * (tint.rgb + glowTone * lit * lit), haze, smoothstep(hazeRange.x, hazeRange.y, gl_Position.w) * tint.a), tone.a);
	}
`;

export const MODEL_FRAGMENT = `
	precision highp float;

	uniform mat3 fromPicture;
	uniform vec4 cardShape;
	uniform vec4 folds;
	varying vec4 color;
	varying float brightness;

	void main() {
		gl_FragColor = vec4(min(color.rgb, 1.0) * color.a, color.a);

		if (folds.w > 0.0) {
			vec3 spot = fromPicture * vec3(gl_FragCoord.xy, 1.0);
			vec2 corner = abs(spot.xy / spot.z - cardShape.xy) - cardShape.xy + cardShape.z;
			float outside = length(max(corner, 0.0)) + min(max(corner.x, corner.y), 0.0) - cardShape.z;
			float light = brightness / folds.x - 1.0;
			float white = max(light, 0.0) * folds.y * 0.4;
			float dark = max(-light, 0.0) * folds.y * 2.0;

			gl_FragColor = mix(gl_FragColor, vec4(vec3(white), min(1.0, white + dark)), clamp(0.5 - folds.z - outside / cardShape.w, 0.0, 1.0));
		}
	}
`;

export const SEA_VERTEX = `
	precision highp float;

	attribute vec4 fromPlace;
	attribute vec4 toPlace;
	uniform float beat;
	uniform vec4 shift;
	uniform vec4 shadows[2];
	uniform vec3 darkZones[6];
	uniform vec3 lightZones[6];
	uniform vec4 shallows[2];
	uniform vec4 lamps[4];
	uniform vec3 lampTone;
	uniform vec3 tint;
	uniform vec3 haze;
	uniform vec2 hazeRange;
	varying vec2 inside;
	varying vec3 darkColor;
	varying vec3 lightColor;
	${PROJECTION}
	float swell(vec2 at) {
		return 11.0 * sin(at.x * 0.0041 + at.y * 0.0023 + beat * 0.4) + 8.0 * sin(at.y * 0.0057 - at.x * 0.0025 + beat * 0.55);
	}

	float chance(vec2 seed) {
		return fract(sin(dot(mod(seed, 97.0), vec2(12.9898, 78.233))) * 43758.5453);
	}

	void main() {
		vec2 at = fromPlace.xy + shift.xy;
		vec2 middle = fromPlace.zw + shift.xy;
		vec2 tile = floor(toPlace.zw + shift.zw + 0.5);
		vec2 slope = vec2(
			swell(at + vec2(20.0, 0.0)) - swell(at - vec2(20.0, 0.0)),
			swell(at + vec2(0.0, 20.0)) - swell(at - vec2(0.0, 20.0))
		) / 40.0;
		float light = 1.0 + dot(slope, vec2(1.5, -1.9)) + (chance(tile) - 0.5) * 0.035;

		for (int index = 0; index < 2; index += 1) {
			vec2 off = (at - shadows[index].xy) / vec2(520.0, 260.0);

			light *= mix(shadows[index].z, 1.0, smoothstep(0.1, 1.3, dot(off, off)));
		}

		float zone = 5.0;

		for (int index = 0; index < 2; index += 1) {
			zone = min(zone, max(1.0, 1.0 + (distance(at, shallows[index].xy) - shallows[index].z) / 420.0));
		}

		float shine = 0.0;

		for (int index = 0; index < 4; index += 1) {
			float near = max(0.0, 1.0 - distance(at, lamps[index].xy) / lamps[index].z);

			shine += near * near * lamps[index].w;
		}

		gl_Position = project(vec4(at.x, swell(at) - 8.0, at.y, 1.0), 0.0);

		float far = smoothstep(hazeRange.x, hazeRange.y, gl_Position.w);

		darkColor = vec3(0.0);
		lightColor = vec3(0.0);

		for (int index = 0; index < 6; index += 1) {
			float weight = max(0.0, 1.0 - abs(float(index) - zone));

			darkColor += darkZones[index] * weight;
			lightColor += lightZones[index] * weight;
		}

		darkColor = mix(darkColor * light * tint + lampTone * shine * 0.8, haze, far);
		lightColor = mix(lightColor * light * tint + lampTone * shine, haze, far);

		inside = toPlace.xy + floor(beat * 0.5) * vec2(0.03125, 0.015625);
	}
`;

export const SEA_FRAGMENT = `
	precision mediump float;

	uniform sampler2D pattern;
	varying vec2 inside;
	varying vec3 darkColor;
	varying vec3 lightColor;

	void main() {
		gl_FragColor = vec4(mix(darkColor, lightColor, texture2D(pattern, inside).r), 1.0);
	}
`;

export const DROP_VERTEX = `
	precision highp float;

	attribute vec4 fromPlace;
	attribute vec4 tone;
	uniform float focal;
	varying vec4 color;
	${PROJECTION}
	void main() {
		gl_Position = project(vec4(fromPlace.xyz, 1.0), 0.0);
		gl_PointSize = max(1.0, floor(fromPlace.w * focal / gl_Position.w + 0.5));
		color = tone;
	}
`;

export const DROP_FRAGMENT = `
	precision mediump float;

	varying vec4 color;

	void main() {
		gl_FragColor = vec4(color.rgb * color.a, color.a);
	}
`;
