export const PROJECTION = `
	uniform vec4 across;
	uniform vec4 upward;
	uniform vec4 away;
	uniform vec4 lens;
	uniform vec2 depthRange;

	vec4 project(vec4 spot, float pull) {
		float depth = dot(away, spot);

		return vec4(
			dot(across, spot) * lens.x + depth * lens.z,
			dot(upward, spot) * lens.y + depth * lens.w,
			depth * depthRange.x + depthRange.y * (1.0 + pull * 0.00002),
			depth
		);
	}
`;
