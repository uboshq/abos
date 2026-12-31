/**
 * The branch this page was opened in - the hidden `_branch` field that `@csrf` puts in every form. A script that posts a new
 * record by itself must send it too, or the server stops it as "a form from an older page" (KeepsAFormInItsOwnBranch).
 */
export function branchStamp (root = typeof document !== 'undefined' ? document : null) {
    const el = root?.querySelector?.('input[name="_branch"]')

    return el ? String(el.value || '') : ''
}
