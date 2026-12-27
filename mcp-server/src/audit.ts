/** One JSON line per event. Throws when it cannot write, so that nothing is placed without a record. */
import { appendFileSync } from 'node:fs';

export type Audit = (event: string, details?: Record<string, string | number>) => void;

export function createAudit(file: string | undefined, username: string): Audit {
  return (event, details = {}) => {
    const line = `${JSON.stringify({ at: new Date().toISOString(), user: username, event, ...details })}\n`;
    if (file === undefined) process.stderr.write(line);
    else appendFileSync(file, line, { mode: 0o600 });
  };
}
