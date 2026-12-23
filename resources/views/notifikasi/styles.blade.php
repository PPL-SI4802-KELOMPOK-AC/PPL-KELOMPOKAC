<style>
    .notification-page { max-width: 860px; margin: 0 auto; padding: 24px 0 40px; color: #193c50; }
    .notification-page * { box-sizing: border-box; }
    .notification-heading { margin: 0 0 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
    .notification-heading h1 { margin: 0; font-size: clamp(1.6rem, 3vw, 2rem); line-height: 1.2; color: #173b50; }
    .notification-count { margin: 0; background: #e5eff4; color: #164e63; border-radius: 999px; padding: 7px 13px; font-size: .875rem; font-weight: 650; white-space: nowrap; }
    .notification-page .notification-panel { background: #fff; border: 1px solid #dce5ea; border-radius: 18px; padding: 24px; box-shadow: 0 8px 24px #163b5010; }
    .notification-list { list-style: none; padding: 0; margin: 0; display: grid; gap: 12px; }
    .notification-item { display: grid; grid-template-columns: 44px minmax(0, 1fr) auto; gap: 14px; align-items: center; padding: 16px; border: 1px solid #e0e8ed; border-radius: 12px; background: #fff; }
    .notification-item--unread { background: #f2f8fb; border-color: #cbdfe9; }
    .notification-icon { width: 44px; height: 44px; display: grid; place-items: center; background: #e4eff5; border-radius: 12px; color: #164e63; font-size: 1.15rem; font-weight: 700; }
    .notification-item a { color: #164e63; font-weight: 700; font-size: .94rem; text-decoration: none; overflow-wrap: anywhere; display: inline-block; }
    .notification-item a:hover, .notification-back:hover { text-decoration: underline; }
    .notification-item time { display: block; margin-top: 6px; font-size: .82rem; color: #627785; }
    .notification-pill { display: inline-flex; align-items: center; width: fit-content; padding: 5px 10px; border-radius: 999px; font-size: .78rem; font-weight: 650; line-height: 1.3; white-space: nowrap; color: #486171; background: #edf1f3; }
    .notification-pill--unread { color: #155676; background: #dceefa; }
    .notification-pill--status { color: #175b46; background: #e3f4e9; }
    .notification-pill--rejected { color: #a32835; background: #fce8ea; }
    .notification-pill--processing { color: #925710; background: #fff1d8; }
    .notification-back::before { content: "←"; }
    .notification-back { display: inline-flex; gap: 8px; align-items: center; color: #164e63; font-weight: 600; font-size: .9rem; margin: 0 0 20px; text-decoration: none; }
    .notification-detail { display: grid; gap: 18px; margin: 0; }
    .notification-field { padding-bottom: 16px; border-bottom: 1px solid #e9eef1; }
    .notification-field:last-child { padding-bottom: 0; border-bottom: 0; }
    .notification-field dt { font-size: .82rem; font-weight: 600; color: #657b89; margin: 0 0 7px; }
    .notification-field dd { font-size: 1rem; font-weight: 650; color: #193c50; margin: 0; overflow-wrap: anywhere; }
    .notification-actions { border-top: 1px solid #e9eef1; padding-top: 22px; margin-top: 24px; display: grid; gap: 10px; }
    .notification-actions form { margin: 0; }
    .notification-page .notification-action { display: flex; align-items: center; justify-content: center; min-height: 46px; width: 100%; padding: 12px 18px; border: 1px solid #cbd9e0; border-radius: 10px; background: #fff; color: #164e63; text-decoration: none; font: inherit; font-size: .92rem; font-weight: 700; cursor: pointer; }
    .notification-page .notification-action--primary { background: #164e63; border-color: #164e63; color: #fff; }
    .notification-page .notification-action--danger { border-color: #e9bfc1; color: #b4232c; background: #fff; }
    .notification-page .notification-action:hover { filter: brightness(.96); }
    .notification-page a:focus-visible, .notification-page button:focus-visible { outline: 3px solid #207fa8; outline-offset: 3px; }
    .notification-empty { text-align: center; padding: 38px 12px; margin: 0; color: #627785; }
    .notification-feedback { margin: 0 0 16px; background: #e6f4ed; border: 1px solid #c4e5d3; border-radius: 10px; padding: 12px 16px; color: #286344; }
    .notification-pagination:not(:empty) { margin-top: 18px; }
    @media (max-width: 600px) {
        .notification-page { padding: 18px 0 28px; }
        .notification-page .notification-panel { padding: 16px; }
        .notification-item { grid-template-columns: 36px minmax(0, 1fr); gap: 10px; padding: 12px; }
        .notification-icon { width: 36px; height: 36px; }
        .notification-item > .notification-pill { grid-column: 2; }
    }
</style>
