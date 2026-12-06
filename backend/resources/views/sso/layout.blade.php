<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title', 'Sign in') · NAI TALK</title>
<style>
  :root { color-scheme: light dark; --green: #0f7a4a; --ink: #14221b; --muted: #5d6b63; --line: #d9e2dc; --bg: #f4f7f5; --card: #fff; --bad: #b42318; }
  @media (prefers-color-scheme: dark) { :root { --ink: #e8efea; --muted: #a2b1a8; --line: #2c3a32; --bg: #0e1612; --card: #16211b; --green: #3fbf83; --bad: #ff8a80; } }
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: var(--bg); color: var(--ink); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; padding: 24px; }
  main { width: 100%; max-width: 420px; background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 32px 28px; }
  .brand { font-weight: 700; letter-spacing: .02em; color: var(--green); margin-bottom: 4px; }
  h1 { font-size: 1.35rem; margin: 0 0 6px; }
  p { margin: 0 0 16px; color: var(--muted); }
  label { display: block; font-weight: 600; margin: 14px 0 6px; font-size: .95rem; }
  input { width: 100%; padding: 11px 12px; border: 1px solid var(--line); border-radius: 8px; font: inherit; background: transparent; color: inherit; }
  input:focus { outline: 2px solid var(--green); outline-offset: 1px; }
  button, .btn { display: inline-block; width: 100%; margin-top: 20px; padding: 12px; border: 0; border-radius: 8px; background: var(--green); color: #fff; font: inherit; font-weight: 600; cursor: pointer; text-align: center; text-decoration: none; }
  .secondary { background: transparent; color: var(--ink); border: 1px solid var(--line); }
  .error { color: var(--bad); background: color-mix(in srgb, var(--bad) 10%, transparent); padding: 10px 12px; border-radius: 8px; margin: 12px 0; }
  .status { padding: 10px 12px; border-radius: 8px; background: color-mix(in srgb, var(--green) 12%, transparent); margin: 12px 0; }
  .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: .06em; word-break: break-all; }
  .key { font-size: 1.1rem; padding: 12px; border: 1px dashed var(--line); border-radius: 8px; text-align: center; margin: 8px 0 4px; }
  ol, ul { padding-left: 20px; color: var(--muted); }
  li { margin: 6px 0; }
  .codes { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 16px; padding: 12px; border: 1px dashed var(--line); border-radius: 8px; }
  table { width: 100%; border-collapse: collapse; font-size: .85rem; }
  td { padding: 5px 4px; border-top: 1px solid var(--line); color: var(--muted); }
  small { color: var(--muted); }
</style>
</head>
<body>
<main>
  <div class="brand">NAI TALK</div>
  @yield('content')
</main>
</body>
</html>
