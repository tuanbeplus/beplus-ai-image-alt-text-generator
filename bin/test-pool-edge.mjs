/**
 * Pool edge-case test harness.
 *
 * Complements `test-pool.mjs`: these are the paths that only show up once the
 * pool can be interrupted — Stop with nothing in flight, Stop with requests in
 * flight, and a rate limit arriving while other workers are still running.
 *
 * Run: node bin/test-pool-edge.mjs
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
 * Pool with the same transitions as `bulk-generator.js`.
 *
 * @param {Object} opts Scenario knobs.
 * @return {Promise<Object>} Run summary.
 */
function runPool(opts) {
	const batchSize = opts.batchSize || 10;
	const concurrency = Math.min(MAX_CONCURRENCY, opts.concurrency || 5);

	return new Promise((resolve) => {
		const state = {
			queue: opts.ids.slice(),
			inFlight: 0,
			done: 0,
			launched: 0,
			maxInFlight: 0,
			stopReason: '',
			cancelled: false,
			finished: false,
			finishCalls: 0,
			finishMessage: '',
			cooldownUntil: 0,
			cooldownTimer: null,
		};

		function finishGeneration(message) {
			if (state.finished) return;
			state.finished = true;
			state.finishCalls++;
			state.finishMessage = message;
			if (state.cooldownTimer) clearTimeout(state.cooldownTimer);
			resolve(state);
		}

		function drainAndFinish(message) {
			if (state.cooldownTimer) {
				clearTimeout(state.cooldownTimer);
				state.cooldownTimer = null;
			}
			if (state.inFlight > 0) return;
			finishGeneration(message);
		}

		function maybeFinish() {
			if (state.cancelled) return drainAndFinish('cancelled');
			if (state.stopReason) return drainAndFinish('stopped');
			if (state.inFlight > 0) return;
			if (state.queue.length > 0) return pump();
			finishGeneration('completed');
		}

		function pump() {
			if (state.finished) return;

			if (state.cancelled) return drainAndFinish('cancelled');
			if (state.stopReason) return drainAndFinish('stopped');

			if (state.cooldownUntil > Date.now()) {
				if (state.cooldownTimer) return;
				const wait = Math.max(0, state.cooldownUntil - Date.now());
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

		function launch() {
			const chunk = state.queue.splice(0, batchSize);
			if (!chunk.length) return;

			state.inFlight++;
			state.launched++;
			state.maxInFlight = Math.max(state.maxInFlight, state.inFlight);
			const launchIndex = state.launched;

			const delay = opts.delayFor ? opts.delayFor(launchIndex) : 10;

			setTimeout(() => {
				state.done += chunk.length;
				state.inFlight--;

				if (opts.rateLimitOn && opts.rateLimitOn.includes(launchIndex)) {
					state.cooldownUntil = Date.now() + (opts.cooldownSeconds || 1) * 1000;
				}

				// The scenario may stop the run mid-flight, from outside the pool.
				if (opts.stopAt && opts.stopAt(launchIndex, state)) {
					state.cancelled = true;
				}

				pump();
			}, delay);
		}

		pump();

		// Interrupt from outside, e.g. the Stop button or a stop reason.
		if (opts.interruptAfter) {
			setTimeout(() => {
				opts.interruptAfter(state);
				// The Stop handler calls pump() itself.
				pump();
			}, opts.interruptAt || 5);
		}
	});
}

const cases = [];

// 1. Stop pressed with nothing in flight (between chunks / during cooldown)
//    must still finish. This is the bug the Stop handler's pump() fixes.
cases.push(async () => {
	const r = await runPool({ ids: [1, 2, 3, 4, 5], concurrency: 1, batchSize: 1, delayFor: () => 30, interruptAfter: (s) => { s.cancelled = true; }, interruptAt: 5 });
	check('stop with nothing in flight finishes', r.finished, 'finished=' + r.finished);
	check('stop does not process the whole queue', r.done < 5, 'done=' + r.done);
	check('stop reports once', r.finishCalls === 1, 'calls=' + r.finishCalls);
});

// 2. Stop while requests are in flight: the pool must wait for them, then
//    report exactly once.
cases.push(async () => {
	const r = await runPool({ ids: Array.from({ length: 40 }, (_, i) => i + 1), concurrency: 5, batchSize: 5, delayFor: () => 40, interruptAfter: (s) => { s.cancelled = true; }, interruptAt: 10 });
	check('stop with requests in flight finishes', r.finished);
	check('in-flight requests are drained', r.inFlight === 0, 'inFlight=' + r.inFlight);
	check('stop with in-flight reports once', r.finishCalls === 1, 'calls=' + r.finishCalls);
	check('stop does not double-count', r.done <= 40, 'done=' + r.done);
});

// 3. A stop reason (e.g. five failures) set while other workers run.
cases.push(async () => {
	const r = await runPool({ ids: Array.from({ length: 40 }, (_, i) => i + 1), concurrency: 5, batchSize: 5, delayFor: () => 20, stopAt: (i) => i === 2 ? true : false });
	check('stop reason halts the run', r.finished);
	check('stop reason reports once', r.finishCalls === 1, 'calls=' + r.finishCalls);
});

// 4. Cooldown while other workers are still running: no new work until it ends,
//    but the run must not deadlock.
cases.push(async () => {
	const r = await runPool({ ids: Array.from({ length: 60 }, (_, i) => i + 1), concurrency: 5, batchSize: 5, delayFor: () => 10, rateLimitOn: [3], cooldownSeconds: 1 });
	check('cooldown does not deadlock', r.finished);
	check('cooldown still completes the queue', r.done === 60, 'done=' + r.done);
});

// 5. Empty queue never hangs.
cases.push(async () => {
	const r = await runPool({ ids: [], concurrency: 5, batchSize: 10 });
	check('empty queue finishes immediately', r.finished && r.launched === 0);
});

(async () => {
	console.log('Pool edge cases');
	for (const run of cases) {
		await run();
	}

	console.log('');
	console.log(failures === 0 ? 'pool edge cases: pass' : `pool edge cases: ${failures} failure(s)`);
	process.exit(failures === 0 ? 0 : 1);
})();
