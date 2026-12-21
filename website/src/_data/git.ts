import { execFile } from 'node:child_process';
import { promisify } from 'node:util';

export default async function git(): Promise<{ branch: string }> {
	const { stdout } = await promisify(execFile)('git', ['rev-parse', '--abbrev-ref', 'HEAD']);
	return { branch: stdout.trim() };
}
