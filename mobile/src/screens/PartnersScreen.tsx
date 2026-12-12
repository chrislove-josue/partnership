import React, { useCallback, useEffect, useState } from 'react';
import { Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import { api, getErrorMessage } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { defaultLocalChurchId } from '../utils/church';
import { FilterCard } from '../components/FilterCard';
import { SecondaryButton } from '../components/ui';
import type { Cellule, Church, Donation, Partner } from '../api/types';
import { ImportExportCard } from '../components/ImportExportCard';
import {
  Badge,
  Card,
  colors,
  ConfirmModal,
  DateField,
  EmptyState,
  ErrorView,
  formatDate,
  formatMoney,
  LoadingView,
  PrimaryButton,
  Screen,
  SectionTitle,
  SelectField,
  TextField,
} from '../components/ui';

export function PartnersScreen() {
  const { user } = useAuth();
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [partners, setPartners] = useState<Partner[]>([]);
  const [churches, setChurches] = useState<Church[]>([]);
  const [cellules, setCellules] = useState<Cellule[]>([]);
  const [search, setSearch] = useState('');
  const [churchFilter, setChurchFilter] = useState('');
  const [celluleFilter, setCelluleFilter] = useState('');
  const [editing, setEditing] = useState<Partner | null>(null);
  const [formOpen, setFormOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState('');
  const [toDelete, setToDelete] = useState<Partner | null>(null);

  const [firstName, setFirstName] = useState('');
  const [lastName, setLastName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [handleKc, setHandleKc] = useState('');
  const [address, setAddress] = useState('');
  const [birthdate, setBirthdate] = useState('');
  const [gender, setGender] = useState('');
  const [marriageAnniversary, setMarriageAnniversary] = useState('');
  const [baptized, setBaptized] = useState('0');
  const [baptismDate, setBaptismDate] = useState('');
  const [basicSchoolStatus, setBasicSchoolStatus] = useState('');
  const [churchId, setChurchId] = useState('');
  const [celluleId, setCelluleId] = useState('');
  const [partnerDonations, setPartnerDonations] = useState<Donation[]>([]);
  const [partnerDonationsLoading, setPartnerDonationsLoading] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const query = new URLSearchParams();
      if (search) {
        query.set('search', search);
      }
      if (churchFilter) {
        query.set('church_id', churchFilter);
      }
      if (celluleFilter) {
        query.set('cellule_id', celluleFilter);
      }
      const [partnerData, churchData, celluleData] = await Promise.all([
        api<{ data: Partner[] }>(`/partners${query.toString() ? `?${query}` : ''}`),
        api<{ data: Church[] }>('/churches', ),
        api<{ data: Cellule[] }>('/cellules', ),
      ]);
      setPartners(partnerData.data);
      setChurches(churchData.data);
      setCellules(celluleData.data);
      setChurchId((current) => current || defaultLocalChurchId(churchData.data, user?.assigned_church_id));
    } catch (caught) {
      setError(getErrorMessage(caught, 'Impossible de charger les partenaires.'));
    } finally {
      setLoading(false);
    }
  }, [search, churchFilter, celluleFilter, user?.assigned_church_id]);

  useEffect(() => {
    const timer = setTimeout(() => void load(), 250);
    return () => clearTimeout(timer);
  }, [load]);

  useFocusEffect(useCallback(() => {
    void load();
  }, [load]));

  const churchOptions = churches.map((church) => ({ label: church.name, value: String(church.id) }));
  const celluleOptions = cellules.map((cellule) => ({ label: cellule.name, value: String(cellule.id) }));
  const formCelluleOptions = cellules
    .filter((cellule) => !churchId || cellule.church_id === Number(churchId))
    .map((cellule) => ({ label: cellule.name, value: String(cellule.id) }));
  const genderOptions = [
    { label: 'Masculin', value: 'M' },
    { label: 'Féminin', value: 'F' },
  ];
  const baptizedOptions = [
    { label: 'Non', value: '0' },
    { label: 'Oui', value: '1' },
  ];
  const basicSchoolOptions = [
    { label: 'En cours', value: 'en_cours' },
    { label: 'Diplômé', value: 'diplome' },
  ];

  const resetFilters = () => {
    setSearch('');
    setChurchFilter('');
    setCelluleFilter('');
  };

  const loadPartnerDonations = async (partnerId: number) => {
    setPartnerDonationsLoading(true);
    try {
      const data = await api<{ data: Donation[] }>(`/donations?partner_id=${partnerId}`);
      setPartnerDonations(data.data);
    } catch {
      setPartnerDonations([]);
    } finally {
      setPartnerDonationsLoading(false);
    }
  };

  const openForm = (partner?: Partner) => {
    setFormError('');
    setEditing(partner ?? null);
    setFirstName(partner?.first_name ?? '');
    setLastName(partner?.last_name ?? '');
    setEmail(partner?.email ?? '');
    setPhone(partner?.phone ?? '');
    setHandleKc(partner?.handle_kc ?? '');
    setAddress(partner?.address ?? '');
    setBirthdate(partner?.birthdate ?? '');
    setGender(partner?.gender ?? '');
    setMarriageAnniversary(partner?.marriage_anniversary ?? '');
    setBaptized(partner?.baptized ? '1' : '0');
    setBaptismDate(partner?.baptism_date ?? '');
    setBasicSchoolStatus(partner?.basic_school_status ?? '');
    setChurchId(partner ? String(partner.church_id) : churchId || churchOptions[0]?.value || '');
    setCelluleId(partner?.cellule_id ? String(partner.cellule_id) : '');
    setPartnerDonations([]);
    if (partner) {
      void loadPartnerDonations(partner.id);
    }
    setFormOpen(true);
  };

  const save = async () => {
    setSaving(true);
    setFormError('');
    const body: Record<string, unknown> = {
      first_name: firstName,
      last_name: lastName,
      email: email || null,
      phone: phone || null,
      handle_kc: handleKc || null,
      address: address || null,
      birthdate: birthdate || null,
      gender: gender || null,
      marriage_anniversary: marriageAnniversary || null,
      baptized: baptized === '1',
      baptism_date: baptized === '1' ? (baptismDate || null) : null,
      basic_school_status: basicSchoolStatus || null,
      church_id: Number(churchId),
      cellule_id: celluleId ? Number(celluleId) : null,
    };

    try {
      if (editing) {
        await api(`/partners/${editing.id}`, { method: 'PATCH', body });
      } else {
        await api('/partners', { method: 'POST', body });
      }
      setFormOpen(false);
      await load();
    } catch (caught) {
      setFormError(getErrorMessage(caught, 'Enregistrement impossible.'));
    } finally {
      setSaving(false);
    }
  };

  const remove = async () => {
    if (!toDelete) {
      return;
    }
    try {
      await api(`/partners/${toDelete.id}`, { method: 'DELETE' });
      setToDelete(null);
      await load();
    } catch (caught) {
      setError(getErrorMessage(caught, 'Suppression impossible.'));
      setToDelete(null);
    }
  };

  return (
    <Screen
      title="Partenaires"
      subtitle={`${partners.length} partenaire(s)`}
      actions={<PrimaryButton title="Ajouter" onPress={() => openForm()} />}
    >
      <ImportExportCard
        title="Partenaires Excel"
        help="Colonnes : firstName, lastName, email, phone, handleKC, churchName, celluleName, address, birthdate, donationAmount, donationDate, donationCategoryName."
        importPath="/partners/import"
        templatePath="/partners/template"
        templateFileName="modele_partenaires.xlsx"
        onImported={() => void load()}
      />

      <FilterCard
        query={search}
        onQueryChange={setSearch}
        placeholder="Nom, email, téléphone, handle KC"
        onReset={resetFilters}
        active={Boolean(search || churchFilter || celluleFilter)}
      >
        <SelectField
          label="Église"
          value={churchFilter}
          options={[{ label: 'Toutes les églises', value: '' }, ...churchOptions]}
          onChange={setChurchFilter}
          searchable
        />
        <SelectField
          label="Cellule"
          value={celluleFilter}
          options={[{ label: 'Toutes les cellules', value: '' }, ...celluleOptions]}
          onChange={setCelluleFilter}
          searchable
        />
      </FilterCard>
      <View style={styles.filtersActions}>
        <SecondaryButton title="Actualiser" onPress={() => void load()} />
      </View>

      {loading ? <LoadingView /> : null}
      {!loading && error ? <ErrorView message={error} onRetry={() => void load()} /> : null}
      {!loading && !error && partners.length === 0 ? <EmptyState message="Aucun partenaire trouvé." /> : null}

      {!loading && !error ? partners.map((partner) => (
        <Card key={partner.id}>
          <View style={styles.row}>
            <Text style={styles.name}>{partner.full_name ?? `${partner.first_name} ${partner.last_name}`}</Text>
            <Badge text={partner.church ?? '—'} />
            {partner.is_user ? <Badge text="Compte" color={colors.blue} /> : null}
          </View>
          <Text style={styles.meta}>{partner.phone ?? 'Téléphone non renseigné'}</Text>
          {partner.email ? <Text style={styles.meta}>Email : {partner.email}</Text> : null}
          {partner.handle_kc ? <Text style={styles.meta}>KingsChat : {partner.handle_kc}</Text> : null}
          <Text style={styles.meta}>Total dons : {formatMoney(partner.total_donations ?? 0)}</Text>
          {partner.birthdate ? <Text style={styles.meta}>Naissance : {formatDate(partner.birthdate)}</Text> : null}
          {partner.gender_label ? <Text style={styles.meta}>Genre : {partner.gender_label}</Text> : null}
          {partner.marriage_anniversary ? <Text style={styles.meta}>Anniversaire de mariage : {formatDate(partner.marriage_anniversary)}</Text> : null}
          {partner.baptized ? <Text style={styles.meta}>Baptisé : {partner.baptism_date ? formatDate(partner.baptism_date) : 'oui'}</Text> : null}
          {partner.basic_school_status_label ? <Text style={styles.meta}>École de base : {partner.basic_school_status_label}</Text> : null}
          <View style={styles.actions}>
            <Pressable onPress={() => openForm(partner)}><Text style={styles.edit}>Modifier</Text></Pressable>
            <Pressable onPress={() => setToDelete(partner)}><Text style={styles.delete}>Supprimer</Text></Pressable>
          </View>
        </Card>
      )) : null}

      <Modal visible={formOpen} animationType="slide" onRequestClose={() => setFormOpen(false)}>
        <Screen
          title={editing ? 'Modifier le partenaire' : 'Nouveau partenaire'}
          actions={<Pressable onPress={() => setFormOpen(false)}><Text style={styles.edit}>Fermer</Text></Pressable>}
        >
          <Card>
            <SectionTitle>Identité</SectionTitle>
            <TextField label="Nom" value={lastName} onChangeText={setLastName} />
            <TextField label="Prénom" value={firstName} onChangeText={setFirstName} />
            <SelectField label="Genre" value={gender} options={[{ label: 'Non renseigné', value: '' }, ...genderOptions]} onChange={setGender} />
            <DateField label="Date d’anniversaire" value={birthdate} onChange={setBirthdate} allowEmpty />
            <DateField label="Anniversaire de mariage" value={marriageAnniversary} onChange={setMarriageAnniversary} allowEmpty />

            <SectionTitle>Contact</SectionTitle>
            <TextField label="Adresse email" value={email} onChangeText={setEmail} keyboardType="email-address" />
            <Text style={styles.help}>Plusieurs personnes peuvent partager la même adresse email.</Text>
            <TextField label="Téléphone" value={phone} onChangeText={setPhone} keyboardType="phone-pad" />
            <Text style={styles.help}>Plusieurs personnes peuvent partager le même numéro.</Text>
            <TextField label="Identifiant KingsChat (handle KC)" value={handleKc} onChangeText={setHandleKc} />
            <TextField label="Localité ou quartier" value={address} onChangeText={setAddress} />

            <SectionTitle>Vie dans l’église</SectionTitle>
            <SelectField label="Église" value={churchId} options={churchOptions} onChange={(value) => { setChurchId(value); setCelluleId(''); }} searchable />
            <SelectField
              label="Cellule"
              value={celluleId}
              options={[{ label: 'Aucune', value: '' }, ...formCelluleOptions]}
              onChange={setCelluleId}
              searchable
            />
            <SelectField label="Baptisé ?" value={baptized} options={baptizedOptions} onChange={setBaptized} />
            {baptized === '1' ? (
              <DateField label="Date de baptême" value={baptismDate} onChange={setBaptismDate} allowEmpty />
            ) : null}

            <SectionTitle>Formation</SectionTitle>
            <SelectField
              label="École de base"
              value={basicSchoolStatus}
              options={[{ label: 'Non renseigné', value: '' }, ...basicSchoolOptions]}
              onChange={setBasicSchoolStatus}
            />

            {editing ? (
              <>
                <SectionTitle>Dons du partenaire</SectionTitle>
                {partnerDonationsLoading ? <Text style={styles.meta}>Chargement des dons…</Text> : null}
                {!partnerDonationsLoading && partnerDonations.length === 0 ? (
                  <Text style={styles.meta}>Aucun don enregistré.</Text>
                ) : null}
                {partnerDonations.slice(0, 10).map((donation) => (
                  <Text key={donation.id} style={styles.meta}>
                    {formatDate(donation.date)} · {donation.category ?? '—'} · {formatMoney(donation.amount)}
                  </Text>
                ))}
                {partnerDonations.length > 10 ? (
                  <Text style={styles.meta}>Affichage des 10 dons les plus récents.</Text>
                ) : null}
              </>
            ) : null}

            {formError ? <Text style={styles.error}>{formError}</Text> : null}
            <PrimaryButton title="Enregistrer" onPress={() => void save()} loading={saving} disabled={!firstName || !lastName || !churchId || (baptized === '1' && !baptismDate)} />
          </Card>
        </Screen>
      </Modal>

      <ConfirmModal
        visible={toDelete !== null}
        title="Supprimer ce partenaire ?"
        message="Le partenaire et ses données associées seront supprimés."
        confirmLabel="Supprimer"
        onCancel={() => setToDelete(null)}
        onConfirm={() => void remove()}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', justifyContent: 'space-between', gap: 8, alignItems: 'flex-start' },
  name: { fontSize: 16, fontWeight: '700', color: colors.ink, flex: 1 },
  meta: { fontSize: 13, color: colors.muted, marginTop: 5 },
  help: { fontSize: 12, color: colors.muted, marginTop: -6, marginBottom: 8 },
  actions: { flexDirection: 'row', gap: 18, marginTop: 12 },
  edit: { color: colors.blue, fontWeight: '700', fontSize: 13 },
  delete: { color: colors.red, fontWeight: '700', fontSize: 13 },
  error: { color: colors.red, marginBottom: 12 },
  filtersActions: { marginBottom: 12 },
});
