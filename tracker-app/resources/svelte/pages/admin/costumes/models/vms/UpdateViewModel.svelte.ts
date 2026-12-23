import { SubmitableViewModel, type ISubmitableViewModel, type ITrooperStamps } from "$lib/domains/types.svelte";
import { getRoute } from "$lib/utils";
import { router, useForm } from "@inertiajs/svelte";
import { faceCharacterKey, suggestFaceCharacter } from "../face-character";
import type { ICostumeForm, UpdatePageData } from "../types";

export class UpdateViewModel
    extends SubmitableViewModel<UpdateViewModel, ICostumeForm>
    implements ISubmitableViewModel<ICostumeForm> {

    costume_id: number;
    can_delete: boolean;
    organizations: UpdatePageData["organizations"];
    deletion_impact: UpdatePageData["deletion_impact"];
    face_characters: string[];
    /** Characters only one costume has, lower case. */
    single_costume_face_characters: ReadonlySet<string>;
    /** The face character as saved, lower case. */
    saved_face_character: string;
    trooper_stamps: ITrooperStamps | null;
    show_delete: boolean = $state(false);
    deleting: boolean = $state(false);

    constructor(pageData: UpdatePageData) {
        super();

        this.costume_id = pageData.costume.id;
        this.can_delete = pageData.costume.can_delete;
        this.organizations = pageData.organizations;
        this.deletion_impact = pageData.deletion_impact;
        this.face_characters = pageData.face_characters;
        this.single_costume_face_characters = new Set(
            pageData.single_costume_face_characters.map(faceCharacterKey),
        );
        this.saved_face_character = faceCharacterKey(pageData.costume.face_character ?? "");
        this.trooper_stamps = pageData.costume.trooper_stamps;
        this.show_delete = pageData.confirm_delete;
        this.form = useForm<ICostumeForm>({
            name: pageData.costume.name,
            face_character: pageData.costume.face_character ?? "",
            organization_ids: [...pageData.costume.organization_ids],
        });
    }

    /** The character to offer with one click while the field is empty, or null. */
    get suggested_face_character(): string | null {
        if (this.form.face_character.trim() !== "") {
            return null;
        }

        return suggestFaceCharacter(this.form.name, this.face_characters);
    }

    /**
     * The face character typed in when this costume would be the only one with it (it is now, or
     * no costume has it yet), to explain that; null otherwise.
     */
    get only_costume_face_character(): string | null {
        const typed = this.form.face_character.trim();
        const key = faceCharacterKey(typed);

        if (key === "") {
            return null;
        }

        if (key === this.saved_face_character) {
            return this.single_costume_face_characters.has(key) ? typed : null;
        }

        return this.face_characters.some((character) => faceCharacterKey(character) === key)
            ? null
            : typed;
    }

    useSuggestedFaceCharacter = () => {
        this.form.face_character = this.suggested_face_character ?? "";
    };

    isOffered(organization_id: number): boolean {
        return this.form.organization_ids.includes(organization_id);
    }

    setOffered(organization_id: number, offered: boolean) {
        const others = this.form.organization_ids.filter((id) => id !== organization_id);

        this.form.organization_ids = offered ? [...others, organization_id] : others;
    }

    submit = (e: Event) => {
        e.preventDefault();

        // the update request takes organizations[<id>][selected]=1 for each ticked club
        this.form
            .transform((data) => ({
                name: data.name,
                face_character: data.face_character,
                organizations: Object.fromEntries(
                    data.organization_ids.map((id) => [id, { selected: "1" }]),
                ),
            }))
            .post(getRoute("admin.costumes.update", { costume: this.costume_id }));
    };

    confirmDelete = () => {
        this.show_delete = true;
    };

    cancelDelete = () => {
        this.show_delete = false;
    };

    delete = () => {
        this.deleting = true;

        router.post(getRoute("admin.costumes.destroy", { costume: this.costume_id }), {}, {
            onFinish: () => {
                this.deleting = false;
                this.show_delete = false;
            },
        });
    };
}
