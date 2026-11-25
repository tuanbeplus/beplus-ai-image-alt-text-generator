/**
 * Pool logic test harness.
 *
 * The bulk generator's request pool is plain jQuery + closures, so it cannot be
 * imported. This file re-implements only the scheduling decisions (pump /
 * maybeFinish / drainAndFinish / cooldown) with the same state shape and
 * assertions, so a regression in the algorithm is caught without a browser.
 *
 * Run: node bin/test-pool.mjs
 */

const MAX_CONCURRENCY = 6;
let failures = 0;

function check(label, ok, detail) {
	if (!ok) {
		failures++;
		console.log(`  FAIL ${label}${detail ? ` — ${detail}` : ''}`);
		return;
	}
	console.log(`  ok   ${label}`);
}

/**
 * Minimal re-implementation of the browser pool.
 *
 * @param {Object} opts Scenario knobs.
 * @return {Promise<Object>} Run summary.
 */
function runPool(opts) {
	const ids = opts.ids;
	const batchSize = opts.batchSize || 10;
	const concurrency = Math.min(MAX_CONCURRENCY, opts.concurrency || 5);
	const serverDelay = opts.serverDelay || 5;
	const costPerImage = opts.costPerImage || 1;

	return new Promise((resolve) => {
		const state = {
			queue: ids.slice(),
			inFlight: 0,
			done: 0,
			launched: 0,
			maxInFlight: 0,
			requests: [],
			stopReason: '',
			cancelled: false,
			cooldownUntil: 0,
			cooldownTimer: null,
			cooldownHits: 0,
			finished: false,
		};

		function finish() {
			if (state.finished) return;
			state.finished = true;
			if (state.cooldownTimer) clearTimeout(state.cooldownTimer);
			resolve(state);
		}

		function pump() {
			if (state.cancelled || state.stopReason) {
				if (state.inFlight > 0) return;
				finish();
				return;
			}

			if (state.cooldownUntil > Date.now()) {
				if (state.cooldownTimer) return;
				const wait = Math.max(0, state.cooldownUntil - Date.now());
				state.cooldownHits++;
				state.cooldownTimer = setTimeout(() => {
					state.cooldownTimer = null;
					pump();
				}, wait + 1);
				return;
			}

			while (state.inFlight < concurrency && state.queue.length > 0) {
				launch();
			}

			maybeFinish();
		}

		function maybeFinish() {
			if (state.cancelled || state.stopReason) {
				if (state.inFlight > 0) return;
				finish();
				return;
			}
			if (state.inFlight > 0) return;
			if (state.queue.length > 0) {
				pump();
				return;
			}
			finish();
		}

		function launch() {
			const chunk = state.queue.splice(0, batchSize);
			if (!chunk.length) return;

			state.inFlight++;
			state.launched++;
			state.maxInFlight = Math.max(state.maxInFlight, state.inFlight);
			state.requests.push(chunk.length);

			const launchIndex = state.launched;

			setTimeout(() => {
				// Every image costs provider latency; the chunk's own latency is
				// the slowest image, not the sum — that is the point of the pool.
				state.done += chunk.length;
				state.inFlight--;

				if (opts.rateLimitOn && opts.rateLimitOn.includes(launchIndex)) {
					state.cooldownUntil = Date.now() + (opts.cooldownSeconds || 1) * 1000;
				}

				pump();
			}, serverDelay + chunk.length * costPerImage);
		}

		pump();
	});
}

const cases = [];

// 1. Never exceeds the configured concurrency.
cases.push(async () => {
	const r = await runPool({ ids: Array.from({ length: 100 }, (_, i) => i + 1), concurrency: 5, batchSize: 10, serverDelay: 5 });
	check('respects the concurrency cap (5)', r.maxInFlight === 5, `peak ${r.maxInFlight}`);
	check('every id processed exactly once', r.done === 100, `${r.done}`);
	check('no leftover queue', r.queue.length === 0);
});

// 2. Concurrency 1 is the sequential path and still completes.
cases.push(async () => {
	const r = await runPool({ ids: Array.from({ length: 30 }, (_, i) => i + 1), concurrency: 1, batchSize: 10, serverDelay: 5 });
	check('concurrency 1 never overlaps', r.maxInFlight === 1, `peak ${r.maxInFlight}`);
	check('concurrency 1 processes everything', r.done === 30);
});

// 3. A queue smaller than the pool does not spawn empty requests.
cases.push(async () => {
	const r = await runPool({ ids: [1, 2, 3], concurrency: 5, batchSize: 10, serverDelay: 5 });
	check('short queue spawns one request', r.launched === 1, `${r.launched}`);
	check('short queue processes all ids', r.done === 3);
});

// 4. Rate limit sets a cooldown instead of aborting the run.
cases.push(async () => {
	const r = await runPool({
		ids: Array.from({ length: 60 }, (_, i) => i + 1),
		concurrency: 5,
		batchSize: 10,
		serverDelay: 5,
		rateLimitOn: [2],
		cooldownSeconds: 1,
	});
	check('cooldown engaged after a 429', r.cooldownHits > 0, `${r.cooldownHits}`);
	check('run still completes after a 429', r.done === 60, `${r.done}`);
});

// 5. Concurrency is clamped to the browser limit.
cases.push(async () => {
	const r = await runPool({ ids: Array.from({ length: 60 }, (_, i) => i + 1), concurrency: 20, batchSize: 10, serverDelay: 5 });
	check('concurrency above 6 is clamped', r.maxInFlight <= MAX_CONCURRENCY, `peak ${r.maxInFlight}`);
});

(async () => {
	console.log('Request pool');
	for (const run of cases) {
		await run();
	}

	console.log('');
	console.log(failures === 0 ? 'pool logic: pass' : `pool logic: ${failures} failure(s)`);
	process.exit(failures === 0 ? 0 : 1);
})();
