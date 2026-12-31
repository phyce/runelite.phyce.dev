export type Vector = readonly [x: number, y: number, z: number];
export type Matrix = readonly number[];

function combine(outer: Matrix, inner: Matrix): Matrix {
	const result: number[] = [];

	for (let row = 0; row < 12; row += 4) {
		for (let column = 0; column < 4; column += 1) {
			result.push(
				outer[row] * inner[column] +
					outer[row + 1] * inner[column + 4] +
					outer[row + 2] * inner[column + 8] +
					(column === 3 ? outer[row + 3] : 0),
			);
		}
	}

	return result;
}

export function chain(...matrices: Matrix[]): Matrix {
	return matrices.reduce(combine);
}

export function move(x: number, y: number, z: number): Matrix {
	return [1, 0, 0, x, 0, 1, 0, y, 0, 0, 1, z];
}

export function stretch(x: number, y: number, z: number): Matrix {
	return [x, 0, 0, 0, 0, y, 0, 0, 0, 0, z, 0];
}

export function turnX(angle: number): Matrix {
	return [1, 0, 0, 0, 0, Math.cos(angle), -Math.sin(angle), 0, 0, Math.sin(angle), Math.cos(angle), 0];
}

export function turnY(angle: number): Matrix {
	return [Math.cos(angle), 0, Math.sin(angle), 0, 0, 1, 0, 0, -Math.sin(angle), 0, Math.cos(angle), 0];
}

export function turnZ(angle: number): Matrix {
	return [Math.cos(angle), -Math.sin(angle), 0, 0, Math.sin(angle), Math.cos(angle), 0, 0, 0, 0, 1, 0];
}

export function carry(matrix: Matrix, [x, y, z]: Vector): Vector {
	return [
		matrix[0] * x + matrix[1] * y + matrix[2] * z + matrix[3],
		matrix[4] * x + matrix[5] * y + matrix[6] * z + matrix[7],
		matrix[8] * x + matrix[9] * y + matrix[10] * z + matrix[11],
	];
}

export function crossProduct(first: Vector, second: Vector): Vector {
	return [
		first[1] * second[2] - first[2] * second[1],
		first[2] * second[0] - first[0] * second[2],
		first[0] * second[1] - first[1] * second[0],
	];
}
