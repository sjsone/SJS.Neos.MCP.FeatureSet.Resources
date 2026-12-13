# SJS.Neos.MCP.FeatureSet.Resources

MCP FeatureSet package for **Neos.Media**. Provides tools for browsing, uploading, updating and deleting media assets, plus managing tags and asset collections.

---

> [!NOTE]
> Uploads use data URIs and are subject to payload and memory constraints. See [Upload limits](#upload-limits) before uploading large files.

## FeatureSets & Tools

### MediaFeatureSet (`media_`)

| Tool | Description |
| --- | --- |
| `media_list_collections` | Lists all asset collections with title, asset count and assigned tags |
| `media_list_tags` | Lists tags with parent and child labels and asset count. Supports filtering by parent tag. |
| `media_list_media` | Lists media assets with optional filters for tag label, collection title or a search term matching title, filename or caption. Supports a result limit. |
| `media_detail_media` | Retrieves an asset by its `asset` identifier (UUID) with title, caption, media type, filename, file size, tags and collections |
| `media_upload_media` | Creates a media asset from a data URI, with optional title, caption, tags and collections |
| `media_update_asset` | Updates an asset's title, caption, tags or collection assignments by identifier. Supplied tag and collection lists replace existing assignments. |
| `media_delete_asset` | Deletes an asset by identifier if it is not referenced by content |
| `media_create_tag` | Creates a tag with an optional parent tag |
| `media_delete_tag` | Deletes a tag by label and reparents its children to its parent, if present |
| `media_create_collection` | Creates an asset collection with optional initial tags |
| `media_delete_collection` | Deletes a collection by title while retaining its assets |

## Upload limits

Uploads via `media_upload_media` require a data URI.
Base64 encoding increases the payload size by about 33% (a 10 MiB file becomes roughly 13.3 MiB before JSON overhead).

The tool currently has no explicit file-size limit, but MCP client and proxy request limits, PHP memory limits and timeouts can restrict uploads.
The encoded payload and decoded file are held in memory and request logging and image thumbnail generation add overhead.
PHP's `upload_max_filesize` setting does not directly limit these JSON uploads.
