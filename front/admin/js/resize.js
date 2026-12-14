/**
 * Réduit une photo avant l'envoi (2000 pixels de côté au plus) : envoi rapide même avec une connexion lente,
 * et pas de refus du serveur pour une photo de téléphone trop lourde. Les GIF (animés) sont envoyés tels quels.
 */
const MAX_SIDE = 2000;
const MAX_BYTES = 6 * 1024 * 1024;
const ACCEPTED = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

export class ImageError extends Error {}

/** @returns {Promise<File>} */
export async function prepareImage(file) {
    if (!ACCEPTED.includes(file.type)) {
        throw new ImageError('Formats acceptés : JPG, PNG, WebP ou GIF.');
    }
    if (file.type === 'image/gif') {
        if (file.size > MAX_BYTES) throw new ImageError('Image trop lourde : 6 Mo au plus.');
        return file;
    }

    let bitmap;
    try {
        bitmap = await createImageBitmap(file);
    } catch {
        throw new ImageError('Cette image ne peut pas être lue. Essayez une autre photo.');
    }

    const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
    if (scale === 1 && file.size <= 1.5 * 1024 * 1024) {
        bitmap.close();
        return file;
    }

    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    // Un PNG (logo) garde sa transparence ; une photo devient un JPEG léger.
    const type = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, type, 0.85));
    if (!blob) throw new ImageError('Cette image ne peut pas être préparée. Essayez une autre photo.');
    if (blob.size > MAX_BYTES) throw new ImageError('Image trop lourde, même réduite : 6 Mo au plus.');

    const name = file.name.replace(/\.[^.]+$/, '') + (type === 'image/png' ? '.png' : '.jpg');
    return new File([blob], name, { type });
}
