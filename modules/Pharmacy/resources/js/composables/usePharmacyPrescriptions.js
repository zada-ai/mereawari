import axios from 'axios';

export function usePharmacyPrescriptions() {
  async function fetchPending() {
    const response = await axios.get('/api/v1/pharmacy/prescriptions/pending', { withCredentials: true });

    return response.data?.data ?? null;
  }

  async function upload(file) {
    const formData = new FormData();
    formData.append('file', file);

    const response = await axios.post('/api/v1/pharmacy/prescriptions', formData, {
      withCredentials: true,
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    return response.data?.data ?? null;
  }

  return {
    fetchPending,
    upload,
  };
}
