// Starts the TencentDB Agent Memory gateway for Caliship AI. Reads the project's .env file.
import { readFileSync, existsSync } from 'node:fs';
import { spawn } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const envFile = join(here, '..', '..', '.env');
const env = {};
if (existsSync(envFile)) {
  for (const line of readFileSync(envFile, 'utf8').split(/\r?\n/)) {
    const m = line.match(/^\s*([A-Z_]+)\s*=\s*(.*)$/);
    if (m) env[m[1]] = m[2].trim().replace(/^["']|["']$/g, '');
  }
}
const server = join('node_modules', '@tencentdb-agent-memory', 'memory-tencentdb', 'src', 'gateway', 'server.ts');
spawn(process.execPath, ['--import', 'tsx', server], {
  cwd: here,
  stdio: 'inherit',
  env: {
    ...process.env,
    TDAI_DATA_DIR: join(here, 'data'),
    TDAI_GATEWAY_HOST: '127.0.0.1',
    TDAI_GATEWAY_PORT: '8421',
    TDAI_GATEWAY_API_KEY: env.TDAI_GATEWAY_API_KEY || 'caliship-local',
    // The gateway uses Gemini's OpenAI-compatible endpoint to distil long-term memories.
    TDAI_LLM_BASE_URL: 'https://generativelanguage.googleapis.com/v1beta/openai',
    TDAI_LLM_API_KEY: env.GEMINI_API_KEY || '',
    TDAI_LLM_MODEL: env.GEMINI_MODEL || 'gemini-3.1-flash-lite',
  },
});
